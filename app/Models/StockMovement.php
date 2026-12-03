<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class StockMovement extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'storage_id',
        'quantity_change',
        'quantity_before',
        'quantity_after',
        'type', // 'Entrada', 'Salida'
        'notes',
    ];

    protected $casts = [
        'quantity_change' => 'decimal:2',
        'quantity_before' => 'decimal:2',
        'quantity_after' => 'decimal:2',
    ];

    /**
     * Registra un movimiento guardando la existencia real del almacén antes y después.
     * Debe invocarse después de aplicar el cambio de cantidad en el almacén, porque
     * la existencia posterior se toma del valor actual del almacén.
     */
    public static function record(array $attributes): self
    {
        $storageId = $attributes['storage_id'] ?? null;

        if ($storageId !== null) {
            $quantity = abs((float) ($attributes['quantity_change'] ?? 0));
            $change = ($attributes['type'] ?? null) === 'Entrada' ? $quantity : -$quantity;
            $currentQuantity = (float) Storage::query()->whereKey($storageId)->value('quantity');

            $attributes['quantity_before'] = round($currentQuantity - $change, 2);
            $attributes['quantity_after'] = round($currentQuantity, 2);
        }

        return static::create($attributes);
    }

    /**
     * Completa la existencia antes y después de los movimientos históricos que no
     * la tienen guardada, reconstruyéndola desde el stock actual del almacén.
     */
    public static function attachStockBalances(iterable $movements): void
    {
        $rows = collect($movements)->filter(
            fn ($movement) => $movement->storage_id !== null
                && ($movement->quantity_before === null || $movement->quantity_after === null)
        );

        if ($rows->isEmpty()) {
            return;
        }

        $storageQuantities = Storage::query()
            ->whereIn('id', $rows->pluck('storage_id')->unique()->values()->all())
            ->pluck('quantity', 'id');

        $pending = $rows->keyBy('id');
        $running = [];    // storage_id => suma de cambios desde el movimiento más reciente
        $cumulative = []; // movement_id => suma del propio movimiento y todos los más recientes
        $settled = 0;

        DB::table('stock_movements')
            ->whereIn('storage_id', $rows->pluck('storage_id')->unique()->values()->all())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->select(['id', 'storage_id', 'quantity_change', 'type'])
            ->cursor()
            ->each(function ($movement) use (&$running, &$cumulative, &$settled, $pending) {
                $storageId = $movement->storage_id;
                $running[$storageId] = ($running[$storageId] ?? 0.0)
                    + static::signedStockChange($movement->type, $movement->quantity_change);

                if ($pending->has($movement->id)) {
                    $cumulative[$movement->id] = $running[$storageId];
                    $settled++;
                }

                // Ya se obtuvo el saldo de todos los movimientos solicitados.
                return $settled < $pending->count();
            });

        $rows->each(function ($movement) use ($cumulative, $storageQuantities) {
            $change = static::signedStockChange($movement->type, $movement->quantity_change);
            $currentStock = (float) ($storageQuantities[$movement->storage_id] ?? 0);
            $quantityBefore = $currentStock - ($cumulative[$movement->id] ?? $change);

            $movement->setAttribute('quantity_before', round($quantityBefore, 2));
            $movement->setAttribute('quantity_after', round($quantityBefore + $change, 2));
            // El dato no se guardó con el movimiento: se reconstruyó a partir del historial.
            $movement->setAttribute('quantity_estimated', true);
        });
    }

    /**
     * Cambio que el movimiento aplica al stock: positivo para entradas y negativo para salidas.
     */
    private static function signedStockChange(?string $type, $quantityChange): float
    {
        $quantity = abs((float) $quantityChange);

        return $type === 'Entrada' ? $quantity : -$quantity;
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function storage()
    {
        return $this->belongsTo(Storage::class);
    }
}