<?php

namespace App\Console\Commands;

use App\Services\ShippingBoardService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class CloseLegacyShipments extends Command
{
    /**
     * Cierra los envios pendientes de ordenes anteriores al corte para que no
     * aparezcan en el tablero de embarques ni cuenten en sus estadisticas.
     *
     * @var string
     */
    protected $signature = 'embarques:close-legacy
        {--cutoff=2026-03-01 : Fecha de corte YYYY-MM-DD (se cierra lo anterior)}
        {--dry-run : Solo cuenta los envios afectados sin modificar la base de datos}';

    /**
     * @var string
     */
    protected $description = 'Marca como Enviado los envios pendientes de ordenes anteriores a marzo 2026 y los excluye de las estadisticas de embarques.';

    public function handle()
    {
        $dryRun = (bool) $this->option('dry-run');

        try {
            $cutoff = Carbon::parse((string) $this->option('cutoff'))->startOfDay();
        } catch (Throwable $e) {
            $this->error('Fecha de corte invalida. Usa el formato YYYY-MM-DD.');
            return 1;
        }

        $legacyShipmentIds = DB::table('shipments')
            ->join('sales', 'sales.id', '=', 'shipments.sale_id')
            ->where('sales.created_at', '<', $cutoff->format('Y-m-d H:i:s'))
            ->where('shipments.status', '!=', 'Enviado')
            ->orderBy('shipments.id')
            ->pluck('shipments.id');

        if ($legacyShipmentIds->isEmpty()) {
            $this->info("No se encontraron envios pendientes de ordenes anteriores a {$cutoff->format('Y-m-d')}.");
            return 0;
        }

        if ($dryRun) {
            $saleCount = DB::table('shipments')
                ->whereIn('id', $legacyShipmentIds->all())
                ->distinct()
                ->count('sale_id');

            $this->info("DRY RUN: se cerrarian {$legacyShipmentIds->count()} envio(s) de {$saleCount} orden(es) anteriores a {$cutoff->format('Y-m-d')} (no se modifico ningun registro).");
            return 0;
        }

        try {
            $now = now();
            $affectedSaleIds = [];

            foreach ($legacyShipmentIds->chunk(500) as $chunk) {
                $ids = $chunk->values()->all();

                DB::transaction(function () use ($ids, $now, &$affectedSaleIds) {
                    $shipments = DB::table('shipments')
                        ->whereIn('id', $ids)
                        ->get(['id', 'sale_id']);

                    DB::table('shipments')
                        ->whereIn('id', $ids)
                        ->update([
                            'status' => 'Enviado',
                            'sent_at' => DB::raw('COALESCE(sent_at, promise_date, entered_shipping_at, created_at)'),
                            'sent_by' => 'Cierre histórico',
                            'sent_registered_by' => 'Sistema (migración)',
                            'updated_at' => $now,
                        ]);

                    $events = [];

                    foreach ($shipments as $shipment) {
                        $affectedSaleIds[(int) $shipment->sale_id] = true;
                        $events[] = [
                            'shipment_id' => $shipment->id,
                            'type' => ShippingBoardService::LEGACY_CLOSED_EVENT,
                            'event_at' => $now,
                            'user_name' => 'Sistema',
                            'description' => 'Envío cerrado por migración histórica: orden anterior a marzo 2026 sin flujo ENVIAR disponible.',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    DB::table('shipment_shipping_events')->insert($events);
                });
            }

            $updatedSales = 0;

            foreach (array_keys($affectedSaleIds) as $saleId) {
                $hasPendingShipments = DB::table('shipments')
                    ->where('sale_id', $saleId)
                    ->where('status', '!=', 'Enviado')
                    ->exists();

                if (!$hasPendingShipments) {
                    $updatedSales += DB::table('sales')
                        ->where('id', $saleId)
                        ->update(['status' => 'Enviada']);
                }
            }

            $message = "Listo. Se cerraron {$legacyShipmentIds->count()} envio(s) historic(s); {$updatedSales} orden(es) quedaron como Enviada.";
            $this->info($message);
            Log::info($message, [
                'cutoff' => $cutoff->format('Y-m-d'),
                'shipments' => $legacyShipmentIds->count(),
                'sales' => $updatedSales,
            ]);
        } catch (Throwable $e) {
            $this->error('Error al cerrar envios historicos: ' . $e->getMessage());
            Log::error('Error en embarques:close-legacy', [
                'cutoff' => $cutoff->format('Y-m-d'),
                'error' => $e->getMessage(),
            ]);
            return 1;
        }

        return 0;
    }
}
