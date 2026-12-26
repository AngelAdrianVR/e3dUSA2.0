<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Branch;
use App\Models\Holiday;
use App\Models\Product;
use App\Models\Production;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\ShipmentPromiseDateHistory;
use App\Models\ShipmentShippingEvent;
use App\Models\User;
use App\Services\ShippingBoardService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ShippingBoardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('public');
    }

    public function test_business_days_skip_weekends_and_configured_holidays(): void
    {
        Holiday::create([
            'name' => 'Navidad',
            'date' => '2023-12-25',
            'is_active' => true,
        ]);

        $service = app(ShippingBoardService::class);

        $start = Carbon::create(2026, 12, 24, 9, 0, 0);
        $end = Carbon::create(2026, 12, 28, 9, 0, 0);

        // Jueves 24 -> lunes 28: se excluye viernes 25 (festivo) y el fin de semana.
        $this->assertSame(1, $service->businessDaysBetween($start, $end));
    }

    public function test_promise_date_changes_are_kept_in_history(): void
    {
        $user = User::factory()->create(['name' => 'Vendedor Prueba']);
        $sale = $this->makeSale($user);
        $shipment = $sale->shipments()->create([
            'status' => 'Pendiente',
            'promise_date' => '2026-12-30',
        ]);

        $this->assertSame('2026-12-30', $shipment->fresh()->original_promise_date);

        $this->actingAs($user);

        $shipment->update(['promise_date' => '2027-01-05']);

        $history = ShipmentPromiseDateHistory::where('shipment_id', $shipment->id)->first();

        $this->assertNotNull($history);
        $this->assertSame('2026-12-30', $history->previous_date->format('Y-m-d'));
        $this->assertSame('2027-01-05', $history->new_date->format('Y-m-d'));
        $this->assertSame('Vendedor Prueba', $history->changed_by_name);
        $this->assertSame('2026-12-30', $shipment->fresh()->original_promise_date);
    }

    public function test_ready_sale_registers_shipping_entry_once(): void
    {
        $sale = $this->makeSale(User::factory()->create(), 'muestra');
        $sale->update(['authorized_at' => now()]);
        $shipment = $sale->shipments()->create([
            'status' => 'Pendiente',
            'promise_date' => now()->addDays(3)->toDateString(),
        ]);

        $sale->setRelation('productions', collect());
        $sale->registerShippingEntries();

        $shipment->refresh();

        $this->assertNotNull($shipment->entered_shipping_at);
        $this->assertTrue(
            ShipmentShippingEvent::where('shipment_id', $shipment->id)->where('type', 'entrada')->exists()
        );
    }

    public function test_production_finished_sale_requires_tentative_dates_per_partiality(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('sales.store'), [
                'type' => 'venta',
                'oce_status' => 'NO MANEJA OC',
                'is_high_priority' => false,
                'products' => [],
                'shipments' => [
                    ['products' => []],
                ],
            ])
            ->assertSessionHasErrors(['shipments.0.promise_date']);
    }

    public function test_oce_request_evidence_is_required_for_waiting_oc_when_enabled(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('sales.store'), [
                'type' => 'venta',
                'oce_status' => 'EN ESPERA DE OC',
                'is_high_priority' => false,
                'products' => [],
                'shipments' => [
                    ['promise_date' => now()->addDays(5)->toDateString(), 'products' => []],
                ],
            ])
            ->assertSessionHasErrors(['oce_request_evidence']);

        $this->actingAs(User::factory()->create())
            ->post(route('sales.store'), [
                'type' => 'venta',
                'oce_status' => 'EN ESPERA DE OC',
                'is_high_priority' => false,
                'products' => [],
                'oce_request_evidence' => [UploadedFile::fake()->create('solicitud.jpg', 100, 'image/jpeg')],
                'shipments' => [
                    ['promise_date' => now()->addDays(5)->toDateString(), 'products' => []],
                ],
            ])
            ->assertSessionDoesntHaveErrors(['oce_request_evidence']);
    }

    public function test_oce_request_evidence_is_optional_when_setting_is_disabled(): void
    {
        Setting::set(Setting::REQUIRE_OCE_REQUEST_EVIDENCE, '0');

        $this->actingAs(User::factory()->create())
            ->post(route('sales.store'), [
                'type' => 'venta',
                'oce_status' => 'EN ESPERA DE OC',
                'is_high_priority' => false,
                'products' => [],
                'shipments' => [
                    ['promise_date' => now()->addDays(5)->toDateString(), 'products' => []],
                ],
            ])
            ->assertSessionDoesntHaveErrors(['oce_request_evidence']);
    }

    public function test_embarques_view_is_available_to_any_authenticated_user(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('shipments.embarques'))
            ->assertOk();
    }

    public function test_oc_wait_can_be_registered_and_closed(): void
    {
        $permission = Permission::findOrCreate('Editar información de envío', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $user = User::factory()->create();
        $user->givePermissionTo($permission);

        $sale = $this->makeSale($user);
        $shipment = $sale->shipments()->create([
            'status' => 'Pendiente',
            'promise_date' => now()->addDays(2)->toDateString(),
        ]);

        $this->actingAs($user)
            ->post(route('shipments.embarques.oc-wait.start', $shipment), [
                'reason' => 'El cliente aún no envía la OC',
            ])
            ->assertSessionHasNoErrors();

        $shipment->refresh();
        $this->assertTrue($shipment->isWaitingOc());
        $this->assertSame('El cliente aún no envía la OC', $shipment->oc_wait_reason);
        $this->assertSame($user->name, $shipment->oc_wait_started_by);

        $this->actingAs($user)
            ->post(route('shipments.embarques.oc-wait.end', $shipment))
            ->assertSessionHasNoErrors();

        $shipment->refresh();
        $this->assertFalse($shipment->isWaitingOc());
        $this->assertNotNull($shipment->oc_wait_ended_at);
        $this->assertSame($user->name, $shipment->oc_wait_ended_by);
    }

    public function test_waiting_oc_state_is_derived_from_sale_oce_status(): void
    {
        $sale = $this->makeSale(User::factory()->create());
        $sale->update([
            'authorized_at' => now(),
            'oce_status' => 'EN ESPERA DE OC',
        ]);

        $sale->shipments()->create([
            'status' => 'Pendiente',
            'promise_date' => now()->addDays(2)->toDateString(),
        ]);

        $sale->registerShippingEntries();

        $service = app(ShippingBoardService::class);
        $service->minSaleId = 0;
        $pending = $service->pendingShipments();

        $this->assertCount(1, $pending);
        $this->assertTrue($pending->first()['is_waiting_oc']);
        $this->assertSame('morado', $pending->first()['semaforo']);

        $sale->update(['oce_status' => 'OC CARGADO']);

        $pendingAfter = $service->pendingShipments();

        $this->assertCount(1, $pendingAfter);
        $this->assertFalse($pendingAfter->first()['is_waiting_oc']);
        $this->assertNotNull($pendingAfter->first()['oc_wait_ended_at']);
    }

    public function test_shipping_board_ignores_orders_before_ov_3540(): void
    {
        $owner = User::factory()->create();

        $oldSale = $this->makeSale($owner);
        Sale::whereKey($oldSale->id)->update(['id' => 3539, 'authorized_at' => now()]);
        $oldSale->id = 3539;
        $oldSale->authorized_at = now();

        $newSale = $this->makeSale($owner);
        Sale::whereKey($newSale->id)->update(['id' => 3540, 'authorized_at' => now()]);
        $newSale->id = 3540;
        $newSale->authorized_at = now();

        $oldSale->shipments()->create([
            'status' => 'Pendiente',
            'promise_date' => now()->addDays(2)->toDateString(),
        ]);

        $newSale->shipments()->create([
            'status' => 'Pendiente',
            'promise_date' => now()->addDays(2)->toDateString(),
        ]);

        $pending = app(ShippingBoardService::class)->pendingShipments();

        $this->assertCount(1, $pending);
        $this->assertSame(3540, $pending->first()['sale_id']);
    }

    public function test_pending_shipments_are_sorted_newest_first(): void
    {
        $owner = User::factory()->create();

        $olderSale = $this->createReadySale($owner, 3901);
        $newerSale = $this->createReadySale($owner, 3902);

        $olderSale->shipments()->create([
            'status' => 'Pendiente',
            'promise_date' => now()->addDays(2)->toDateString(),
            'entered_shipping_at' => '2026-01-10 10:00:00',
        ]);

        $newerSale->shipments()->create([
            'status' => 'Pendiente',
            'promise_date' => now()->addDays(2)->toDateString(),
            'entered_shipping_at' => '2026-02-10 10:00:00',
        ]);

        $pending = app(ShippingBoardService::class)->pendingShipments();

        $this->assertSame([3902, 3901], $pending->pluck('sale_id')->all());
    }

    public function test_embarques_defaults_to_logged_in_user_but_can_show_all(): void
    {
        // El id 1 esta reservado para soporte; los vendedores de prueba inician en 2.
        User::factory()->create(['name' => 'Soporte']);
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $ownSale = $this->createReadySale($owner, 4100);
        $otherSale = $this->createReadySale($other, 4101);

        $ownSale->shipments()->create([
            'status' => 'Pendiente',
            'promise_date' => now()->addDays(2)->toDateString(),
        ]);

        $otherSale->shipments()->create([
            'status' => 'Pendiente',
            'promise_date' => now()->addDays(2)->toDateString(),
        ]);

        $this->actingAs($owner)
            ->get(route('shipments.embarques'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('embarques.filters.seller_id', $owner->id)
                ->where('embarques.pending.total', 1)
                ->where('embarques.pending.data.0.sale_id', 4100)
            );

        $this->actingAs($owner)
            ->get(route('shipments.embarques', ['seller_id' => 'all']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('embarques.filters.seller_id', 'all')
                ->where('embarques.pending.total', 2)
            );
    }

    public function test_seller_filter_applies_to_records_and_stats_while_ranking_remains_global(): void
    {
        User::factory()->create(['name' => 'Soporte']);
        $owner = User::factory()->create(['name' => 'Vendedor Uno']);
        $other = User::factory()->create(['name' => 'Vendedor Dos']);

        $this->createReadySale($owner, 4200)->shipments()->create([
            'status' => 'Pendiente',
            'promise_date' => now()->addDays(2)->toDateString(),
        ]);

        $this->createReadySale($other, 4201)->shipments()->create([
            'status' => 'Pendiente',
            'promise_date' => now()->addDays(2)->toDateString(),
        ]);

        // El filtro de vendedor de la columna izquierda alimenta tabla y estadísticas.
        $this->actingAs($owner)
            ->get(route('shipments.embarques', ['seller_id' => $other->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('embarques.filters.seller_id', $other->id)
                ->where('embarques.pending.total', 1)
                ->where('embarques.pending.data.0.seller_id', $other->id)
                ->where('embarques.indicators.total_pending', 1)
                ->where('embarques.indicators.pending_by_seller.0.seller_id', $other->id)
                ->has('embarques.delay_ranking_by_seller', 2)
            );

        $this->actingAs($owner)
            ->get(route('shipments.embarques', ['seller_id' => 'all']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('embarques.filters.seller_id', 'all')
                ->where('embarques.pending.total', 2)
                ->where('embarques.indicators.total_pending', 2)
            );
    }

    public function test_stats_and_sellers_exclude_support_user_and_inactive_sellers(): void
    {
        $support = User::factory()->create(['name' => 'Soporte']);
        $inactive = User::factory()->create(['name' => 'Vendedor Inactivo', 'is_active' => false]);
        $active = User::factory()->create(['name' => 'Vendedor Activo']);

        foreach ([$support, $inactive, $active] as $index => $seller) {
            $this->createReadySale($seller, 4400 + $index)->shipments()->create([
                'status' => 'Pendiente',
                'promise_date' => now()->addDays(2)->toDateString(),
            ]);
        }

        $this->actingAs($active)
            ->get(route('shipments.embarques', ['seller_id' => 'all']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('embarques.indicators.total_pending', 1)
                ->where('embarques.indicators.pending_by_seller.0.seller_id', $active->id)
                ->has('embarques.delay_ranking_by_seller', 1)
                ->where('embarques.delay_ranking_by_seller.0.seller_id', $active->id)
                ->has('embarques.sellers', 1)
                ->where('embarques.sellers.0.id', $active->id)
            );

        // El filtro por defecto del usuario de soporte cae en "todos".
        $this->actingAs($support)
            ->get(route('shipments.embarques'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('embarques.filters.seller_id', 'all')
            );
    }

    public function test_delay_ranking_orders_sellers_from_most_delayed_to_best(): void
    {
        User::factory()->create(['name' => 'Soporte']);
        $lateSeller = User::factory()->create(['name' => 'Vendedor con Retraso']);
        $goodSeller = User::factory()->create(['name' => 'Vendedor al Día']);

        $this->createReadySale($lateSeller, 4300)->shipments()->create([
            'status' => 'Enviado',
            'promise_date' => now()->subDays(10)->toDateString(),
            'entered_shipping_at' => now()->subDays(12),
            'sent_at' => now()->subDays(2),
        ]);

        $this->createReadySale($goodSeller, 4301)->shipments()->create([
            'status' => 'Enviado',
            'promise_date' => now()->subDays(2)->toDateString(),
            'entered_shipping_at' => now()->subDays(5),
            'sent_at' => now()->subDays(3),
        ]);

        $this->actingAs($goodSeller)
            ->get(route('shipments.embarques'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('embarques.delay_ranking_by_seller.0.seller_id', $lateSeller->id)
                ->where('embarques.delay_ranking_by_seller.0.delayed_count', 1)
                ->where('embarques.delay_ranking_by_seller.1.seller_id', $goodSeller->id)
                ->where('embarques.delay_ranking_by_seller.1.delayed_count', 0)
                ->where('embarques.delay_ranking_by_seller.1.delay_days_total', 0)
            );
    }

    public function test_legacy_shipments_before_march_2026_are_closed_and_excluded_from_stats(): void
    {
        User::factory()->create(['name' => 'Soporte']);
        $seller = User::factory()->create(['name' => 'Vendedor Antiguo']);

        $legacySale = $this->createReadySale($seller, 4600);
        Sale::whereKey($legacySale->id)->update(['created_at' => '2026-02-15 10:00:00']);
        $legacyShipment = $legacySale->shipments()->create([
            'status' => 'Pendiente',
            'promise_date' => '2026-02-20',
            'entered_shipping_at' => '2026-02-20 09:00:00',
        ]);

        $currentSale = $this->createReadySale($seller, 4601);
        $currentShipment = $currentSale->shipments()->create([
            'status' => 'Pendiente',
            'promise_date' => now()->addDays(2)->toDateString(),
        ]);

        // La URL sólo la puede ejecutar el usuario de soporte (id 1).
        $this->actingAs($seller)
            ->get('/cerrar-embarques-antiguos')
            ->assertForbidden();

        $support = User::where('id', 1)->first();
        $this->actingAs($support)
            ->get('/cerrar-embarques-antiguos?dry_run=1')
            ->assertOk()
            ->assertSee('DRY RUN');
        $this->assertSame('Pendiente', $legacyShipment->fresh()->status);

        $this->artisan('embarques:close-legacy')->assertSuccessful();

        $legacyShipment->refresh();
        $this->assertSame('Enviado', $legacyShipment->status);
        $this->assertSame('Sistema (migración)', $legacyShipment->sent_registered_by);
        $this->assertSame('Enviada', Sale::find($legacySale->id)->status);
        $this->assertSame('Pendiente', $currentShipment->fresh()->status);
        $this->assertDatabaseHas('shipment_shipping_events', [
            'shipment_id' => $legacyShipment->id,
            'type' => 'cierre_historico',
        ]);

        $this->actingAs($seller)
            ->get(route('shipments.embarques', ['seller_id' => 'all']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('embarques.pending.total', 1)
                ->where('embarques.pending.data.0.sale_id', 4601)
                ->where('embarques.history.total', 0)
                ->where('embarques.indicators.total_pending', 1)
                ->where('embarques.indicators.evaluated_count', 0)
            );
    }

    public function test_shipment_update_is_blocked_when_sale_is_not_ready_for_shipping(): void
    {
        $user = User::factory()->create();
        $sale = $this->makeSale($user);
        $sale->update(['status' => 'En Proceso']);

        $shipment = $sale->shipments()->create([
            'status' => 'Pendiente',
            'promise_date' => now()->addDays(2)->toDateString(),
        ]);

        $this->actingAs($user)
            ->put(route('shipments.update', $shipment), [
                'sent_by' => 'Facturación',
                'sent_at' => now()->format('Y-m-d H:i:s'),
                'notes' => '',
            ])
            ->assertSessionHasErrors(['message']);

        $this->assertSame('Pendiente', $shipment->fresh()->status);
    }

    private function createReadySale(User $owner, int $id): Sale
    {
        $sale = $this->makeSale($owner);
        Sale::whereKey($sale->id)->update(['id' => $id, 'authorized_at' => now()]);
        $sale->id = $id;
        $sale->authorized_at = now();

        return $sale;
    }

    private function makeSale(User $owner, string $type = 'venta'): Sale
    {
        $branch = Branch::create([
            'name' => 'Sucursal de prueba',
            'password' => bcrypt('password'),
            'status' => 'Cliente',
        ]);

        return Sale::create([
            'branch_id' => $branch->id,
            'user_id' => $owner->id,
            'status' => $type === 'muestra' ? 'Autorizada' : 'Preparando Envío',
            'type' => $type,
            'total_amount' => 100,
        ]);
    }
}
