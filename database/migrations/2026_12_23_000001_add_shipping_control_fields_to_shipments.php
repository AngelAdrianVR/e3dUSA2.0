<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->date('original_promise_date')->nullable();
            $table->timestamp('entered_shipping_at')->nullable();
            $table->timestamp('oc_wait_started_at')->nullable();
            $table->timestamp('oc_wait_ended_at')->nullable();
            $table->text('oc_wait_reason')->nullable();
            $table->string('oc_wait_started_by')->nullable();
            $table->string('oc_wait_ended_by')->nullable();
            $table->string('sent_registered_by')->nullable();
        });

        Schema::create('shipment_promise_date_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->date('previous_date')->nullable();
            $table->date('new_date')->nullable();
            $table->unsignedBigInteger('changed_by_user_id')->nullable();
            $table->string('changed_by_name')->nullable();
            $table->timestamps();

            $table->index(['shipment_id', 'created_at']);
        });

        Schema::create('shipment_shipping_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->timestamp('event_at')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['shipment_id', 'event_at']);
        });

        // Conserva la fecha tentativa original de los envios existentes.
        DB::table('shipments')
            ->whereNotNull('promise_date')
            ->whereNull('original_promise_date')
            ->update(['original_promise_date' => DB::raw('promise_date')]);

        $this->backfillShippingEntries();
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_shipping_events');
        Schema::dropIfExists('shipment_promise_date_histories');

        Schema::table('shipments', function (Blueprint $table) {
            $table->dropColumn([
                'original_promise_date',
                'entered_shipping_at',
                'oc_wait_started_at',
                'oc_wait_ended_at',
                'oc_wait_reason',
                'oc_wait_started_by',
                'oc_wait_ended_by',
                'sent_registered_by',
            ]);
        });
    }

    /**
     * Registra el ingreso a embarques de los envios que ya estaban listos
     * (produccion terminada o sin produccion pendiente) antes de esta migracion.
     */
    private function backfillShippingEntries(): void
    {
        DB::table('shipments')
            ->where('status', '!=', 'Enviado')
            ->whereNull('entered_shipping_at')
            ->orderBy('id')
            ->chunkById(500, function ($shipments) {
                foreach ($shipments as $shipment) {
                    $sale = DB::table('sales')
                        ->where('id', $shipment->sale_id)
                        ->first(['id', 'type', 'authorized_at']);

                    if (!$sale) {
                        continue;
                    }

                    $productionStats = DB::table('productions')
                        ->join('sale_products', 'sale_products.id', '=', 'productions.sale_product_id')
                        ->where('sale_products.sale_id', $sale->id)
                        ->selectRaw(
                            'COUNT(*) as total, SUM(CASE WHEN productions.status = ? THEN 0 ELSE 1 END) as not_finished, MAX(productions.finished_at) as finished_at',
                            ['Terminada']
                        )
                        ->first();

                    $ready = false;
                    $entryAt = null;

                    if ($productionStats && (int) $productionStats->total > 0) {
                        $ready = (int) $productionStats->not_finished === 0;
                        $entryAt = $productionStats->finished_at;
                    } elseif ($sale->type === 'muestra') {
                        $ready = !empty($sale->authorized_at);
                        $entryAt = $sale->authorized_at;
                    } else {
                        $hasPendingProduction = DB::table('sale_products')
                            ->where('sale_id', $sale->id)
                            ->where('quantity_to_produce', '>', 0)
                            ->exists();

                        $ready = !$hasPendingProduction && !empty($sale->authorized_at);
                        $entryAt = $sale->authorized_at;
                    }

                    if (!$ready) {
                        continue;
                    }

                    DB::table('shipments')
                        ->where('id', $shipment->id)
                        ->update([
                            'entered_shipping_at' => $entryAt ?? $shipment->created_at ?? now(),
                        ]);
                }
            });
    }
};
