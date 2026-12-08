<?php

namespace App\Jobs;

use App\Models\Sale;
use App\Models\User;
use App\Mail\LowStockNotificationMail;
use App\Notifications\LowStockSaleNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class CheckLowStockAndNotifyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $sale;

    /**
     * Create a new job instance.
     */
    public function __construct(Sale $sale)
    {
        $this->sale = $sale;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        Log::info("Iniciando revisión de stock bajo para la Orden de Venta #{$this->sale->id}");
        
        $lowStockProducts = collect();

        // Cargamos los productos y componentes de la venta para revisar el stock
        $this->sale->load(['saleProducts.product.storages', 'saleProducts.product.components.storages']);

        foreach ($this->sale->saleProducts as $saleProduct) {
            $product = $saleProduct->product;
            if (!$product) continue;

            if ($product->components->isNotEmpty()) {
                // Es un producto compuesto: Solo revisamos el stock de sus componentes
                foreach ($product->components as $component) {
                    $stockComponent = $component->storages->sum('quantity');

                    if (!is_null($component->min_quantity) && $component->min_quantity > 0 && $stockComponent <= $component->min_quantity) {
                        $component->current_stock = $stockComponent;
                        $lowStockProducts->put($component->id, $component);
                    }
                }
            } else {
                // Es un producto simple (sin componentes): Revisamos el stock del producto principal
                $stockFinishedProduct = $product->storages->sum('quantity');

                if (!is_null($product->min_quantity) && $product->min_quantity > 0 && $stockFinishedProduct <= $product->min_quantity) {
                    $product->current_stock = $stockFinishedProduct; // Agregamos un atributo temporal para el correo
                    $lowStockProducts->put($product->id, $product);
                }
            }
        }

        // Si hay productos con stock bajo, notificamos por correo y base de datos
        if ($lowStockProducts->isNotEmpty()) {
            try {
                $targetRoles = [
                    'Almacenista',
                    'Compras',
                    'Samuel',
                    'Super Administrador',
                    'Jefe de producción',
                ];

                $users = User::where('is_active', true)
                    ->whereHas('roles', function ($query) use ($targetRoles) {
                        $query->whereIn('name', $targetRoles);
                    })
                    ->get();

                // Se envía un solo correo por dirección: cuando varios usuarios
                // comparten correo, solo el primero lo recibe y los demás
                // conservan la notificación en la campana.
                $users->groupBy(fn (User $user) => $this->normalizeEmail($user->email) ?: 'user:' . $user->id)
                    ->each(function ($group) use ($lowStockProducts) {
                        $group->values()->each(function (User $user, int $index) use ($lowStockProducts) {
                            $user->notify(new LowStockSaleNotification(
                                $this->sale,
                                $lowStockProducts,
                                $index === 0
                            ));
                        });
                    });

                // Correos adicionales de áreas clave que no necesariamente tienen
                // un usuario con rol dentro del sistema.
                $extraEmails = [
                    'asistente.director@emblemas3d.com',
                    'Key.accounts@emblems3d.com',
                    'procesos.calidad@emblemas3d.com',
                    'gerencia.admon@emblemas3d.com',
                ];

                $userEmailKeys = $users->pluck('email')
                    ->filter()
                    ->map(fn ($email) => $this->normalizeEmail($email))
                    ->unique();

                $emails = collect($extraEmails)
                    ->filter(fn ($email) => !$userEmailKeys->contains($this->normalizeEmail($email)))
                    ->unique(fn ($email) => $this->normalizeEmail($email))
                    ->values()
                    ->all();

                if (!empty($emails)) {
                    Mail::to($emails)->send(new LowStockNotificationMail($this->sale, $lowStockProducts));
                }

                Log::info(
                    "Notificación de stock bajo enviada para la orden {$this->sale->id}. " .
                    "Usuarios notificados: {$users->count()}. Correos adicionales: " . implode(', ', $emails)
                );
            } catch (\Exception $e) {
                Log::error("Error crítico al enviar notificación de stock bajo en la orden {$this->sale->id}: " . $e->getMessage());
            }
        } else {
            Log::info("La orden #{$this->sale->id} fue procesada pero ningún producto llegó a su límite de stock mínimo.");
        }
    }

    private function normalizeEmail(?string $email): string
    {
        return mb_strtolower(trim((string) $email));
    }
}