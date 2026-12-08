<?php

namespace Tests\Feature;

use App\Jobs\CheckLowStockAndNotifyJob;
use App\Models\Brand;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleProduct;
use App\Models\User;
use App\Notifications\LowStockSaleNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class LowStockNotificationsAndCleanupTest extends TestCase
{
    use RefreshDatabase;

    public function test_low_stock_sale_notifies_target_roles_by_database_and_mail(): void
    {
        Mail::fake();
        Queue::fake();

        $roles = ['Almacenista', 'Compras', 'Samuel', 'Super Administrador', 'Jefe de producción'];

        foreach ($roles as $role) {
            Role::findOrCreate($role, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $recipients = collect($roles)->mapWithKeys(function (string $role) {
            $user = User::factory()->create(['is_active' => true]);
            $user->assignRole($role);

            return [$role => $user];
        });

        $seller = User::factory()->create(['is_active' => true]);
        $brand = Brand::create(['name' => 'Test Brand']);

        $product = Product::create([
            'name' => 'Producto de prueba',
            'product_type' => 'catalogo',
            'code' => 'TEST-LOW-STOCK',
            'brand_id' => $brand->id,
            'min_quantity' => 5,
        ]);

        $product->storages()->create(['quantity' => 3]);

        $sale = Sale::create([
            'user_id' => $seller->id,
            'type' => 'venta',
            'status' => 'Pendiente',
        ]);

        SaleProduct::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'price' => 100,
        ]);

        (new CheckLowStockAndNotifyJob($sale))->handle();

        foreach ($recipients as $user) {
            $this->assertDatabaseHas('notifications', [
                'notifiable_id' => $user->id,
                'notifiable_type' => User::class,
                'type' => LowStockSaleNotification::class,
            ]);
        }

        $notification = new LowStockSaleNotification($sale, collect([$product]));
        $data = $notification->toArray($recipients->first());

        $this->assertSame(['database', 'mail'], $notification->via($recipients->first()));
        $this->assertSame('OV-' . $sale->id, $data['folio']);
        $this->assertSame('/sales/' . $sale->id, $data['url']);
    }

    public function test_low_stock_notification_sends_only_one_email_per_address(): void
    {
        Mail::fake();
        Queue::fake();

        Role::findOrCreate('Almacenista', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Dirección compartida por dos usuarios activos; coincide con uno de los
        // correos adicionales para poder medir los envíos con exactitud.
        $sharedEmail = 'asistente.director@emblemas3d.com';

        $first = User::factory()->create(['email' => $sharedEmail, 'is_active' => true]);
        $second = User::factory()->create(['email' => mb_strtoupper($sharedEmail), 'is_active' => true]);
        $first->assignRole('Almacenista');
        $second->assignRole('Almacenista');

        $seller = User::factory()->create(['is_active' => true]);
        $brand = Brand::create(['name' => 'Test Brand']);

        $product = Product::create([
            'name' => 'Producto compartido',
            'product_type' => 'catalogo',
            'code' => 'TEST-SHARED-EMAIL',
            'brand_id' => $brand->id,
            'min_quantity' => 5,
        ]);

        $product->storages()->create(['quantity' => 1]);

        $sale = Sale::create([
            'user_id' => $seller->id,
            'type' => 'venta',
            'status' => 'Pendiente',
        ]);

        SaleProduct::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'price' => 100,
        ]);

        (new CheckLowStockAndNotifyJob($sale))->handle();

        foreach ([$first, $second] as $user) {
            $this->assertDatabaseHas('notifications', [
                'notifiable_id' => $user->id,
                'notifiable_type' => User::class,
                'type' => LowStockSaleNotification::class,
            ]);
        }

        // Los correos de notificación no se registran como mailables en el fake,
        // pero el correo adicional a las áreas clave sí. Solo debe enviarse una
        // vez, sin importar cuántos usuarios compartan la dirección.
        Mail::assertSentCount(1);

        $notification = new LowStockSaleNotification($sale, collect());
        $this->assertSame(['database', 'mail'], $notification->via($first));
        $this->assertSame(['database'], (new LowStockSaleNotification($sale, collect(), false))->via($second));
    }

    public function test_clear_notifications_route_deletes_only_notifications_older_than_30_days(): void
    {
        $user = User::factory()->create();

        $oldId = (string) Str::uuid();
        $recentId = (string) Str::uuid();

        $base = [
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'type' => 'App\\Notifications\\LowStockSaleNotification',
            'data' => json_encode(['title' => 'Prueba']),
            'read_at' => null,
        ];

        DB::table('notifications')->insert([
            $base + [
                'id' => $oldId,
                'created_at' => now()->subDays(31),
                'updated_at' => now()->subDays(31),
            ],
            $base + [
                'id' => $recentId,
                'created_at' => now()->subDays(29),
                'updated_at' => now()->subDays(29),
            ],
        ]);

        $this->get('/clear-notifications')
            ->assertOk();

        $this->assertDatabaseMissing('notifications', ['id' => $oldId]);
        $this->assertDatabaseHas('notifications', ['id' => $recentId]);
    }
}
