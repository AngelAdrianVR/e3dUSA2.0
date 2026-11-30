<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Product;
use App\Models\Production;
use App\Models\ProductionTask;
use App\Models\Sale;
use App\Models\SaleProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductionTestigosAndTimelineTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('public');

        // Las auditorías se deshabilitan en consola por defecto; las pruebas
        // necesitan que se registren para validar el historial.
        config(['audit.console' => true]);

        Role::findOrCreate('Super Administrador', 'web');
        Role::findOrCreate('Auxiliar de producción', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_production_manager_can_upload_replace_and_delete_testigos(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole('Super Administrador');
        $sale = $this->makeSale($manager);

        $this->actingAs($manager)
            ->post(route('productions.testigos.store', $sale), [
                'testigo_type' => 'product',
                'image' => $this->fakeImage('producto.png'),
            ])
            ->assertSessionHasNoErrors();

        $media = $sale->fresh()->getMedia('production_testigo_product');
        $this->assertCount(1, $media);
        $this->assertSame('producto.png', $media->first()->file_name);
        $this->assertSame($manager->id, $media->first()->custom_properties['uploaded_by_id']);

        $this->actingAs($manager)
            ->post(route('productions.testigos.store', $sale), [
                'testigo_type' => 'product',
                'image' => $this->fakeImage('producto-nuevo.png'),
            ])
            ->assertSessionHasNoErrors();

        $media = $sale->fresh()->getMedia('production_testigo_product');
        $this->assertCount(1, $media);
        $this->assertSame('producto-nuevo.png', $media->first()->file_name);

        $this->actingAs($manager)
            ->delete(route('productions.testigos.destroy', ['sale' => $sale, 'media' => $media->first()->id]))
            ->assertSessionHasNoErrors();

        $this->assertCount(0, $sale->fresh()->getMedia('production_testigo_product'));
    }

    public function test_assigned_operator_can_upload_testigos(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('Auxiliar de producción');
        $sale = $this->makeSale();
        $this->makeProductionFor($sale, $operator);

        $this->actingAs($operator)
            ->post(route('productions.testigos.store', $sale), [
                'testigo_type' => 'packaging',
                'image' => $this->fakeImage('empaque.png'),
            ])
            ->assertSessionHasNoErrors();

        $this->assertCount(1, $sale->fresh()->getMedia('production_testigo_packaging'));
    }

    public function test_user_without_production_access_cannot_upload_testigos(): void
    {
        $other = User::factory()->create();
        $sale = $this->makeSale();

        $this->actingAs($other)
            ->post(route('productions.testigos.store', $sale), [
                'testigo_type' => 'folio',
                'image' => $this->fakeImage('folio.png'),
            ])
            ->assertForbidden();

        $this->assertCount(0, $sale->fresh()->getMedia('production_testigo_folio'));
    }

    public function test_sale_owner_can_upload_and_download_testigos_from_sale_details(): void
    {
        $seller = User::factory()->create();
        $sale = $this->makeSale($seller);

        $this->actingAs($seller)
            ->post(route('sales.testigos.store', $sale), [
                'testigo_type' => 'folio',
                'image' => $this->fakeImage('folio-ov.png'),
            ])
            ->assertSessionHasNoErrors();

        $media = $sale->fresh()->getMedia('production_testigo_folio')->first();
        $this->assertNotNull($media);

        $this->actingAs($seller)
            ->get(route('sales.media.download', ['sale' => $sale, 'media' => $media->id]))
            ->assertOk()
            ->assertDownload('folio-ov.png');
    }

    public function test_manager_can_start_and_finish_a_task_from_index_without_adding_good_units_to_stock(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole('Super Administrador');
        $this->actingAs($manager);

        $sale = $this->makeSale($manager);
        $this->makeProductionFor($sale, $manager);

        $production = $sale->fresh()->productions()->first();
        $task = $production->tasks()->first();

        $this->put(route('production-tasks.updateStatus', $task), ['status' => 'En Proceso'])
            ->assertSessionHasNoErrors();

        $this->assertSame('En Proceso', $task->fresh()->status);
        $this->assertSame('En Proceso', $production->fresh()->status);

        $this->put(route('production-tasks.updateStatus', $task), [
            'status' => 'Terminada',
            'scrap' => 0,
            'scrap_items' => [],
        ])->assertSessionHasNoErrors();

        $this->assertSame('Terminada', $task->fresh()->status);
        $this->assertSame('Terminada', $production->fresh()->status);
        // Las piezas terminadas ya no se suman al stock desde la finalización.
        $this->assertEquals(0, $production->fresh()->good_units);
    }

    public function test_sale_timeline_returns_creation_and_production_events(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole('Super Administrador');
        $this->actingAs($manager);

        $sale = $this->makeSale($manager);
        $this->makeProductionFor($sale, $manager);

        $response = $this->getJson(route('sales.timeline', $sale));

        $response->assertOk();
        $titles = collect($response->json('events'))->pluck('title');

        $this->assertTrue($titles->contains('Orden de venta creada'));
        $this->assertTrue($titles->contains('Orden de producción creada'));
    }

    private function fakeImage(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(self::PNG));
    }

    private function makeSale(?User $seller = null): Sale
    {
        $seller ??= User::factory()->create();

        $branch = Branch::create([
            'name' => 'Sucursal de prueba',
            'password' => bcrypt('password'),
            'status' => 'Cliente',
        ]);

        return Sale::create([
            'branch_id' => $branch->id,
            'user_id' => $seller->id,
            'status' => 'Autorizada',
            'type' => 'venta',
            'total_amount' => 100,
        ]);
    }

    private function makeProductionFor(Sale $sale, User $operator): void
    {
        $brand = Brand::create(['name' => 'Marca de prueba']);

        $product = Product::create([
            'name' => 'Producto de prueba',
            'product_type' => 'Producto',
            'code' => 'TEST-' . uniqid(),
            'brand_id' => $brand->id,
            'measure_unit' => 'pz',
        ]);

        $saleProduct = SaleProduct::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'quantity_to_produce' => 10,
            'price' => 10,
        ]);

        $production = Production::create([
            'sale_product_id' => $saleProduct->id,
            'quantity_to_produce' => 10,
            'status' => 'Pendiente',
            'created_by_user_id' => $sale->user_id,
        ]);

        ProductionTask::create([
            'production_id' => $production->id,
            'operator_id' => $operator->id,
            'name' => 'Tarea de prueba',
            'estimated_time_minutes' => 10,
            'status' => 'Pendiente',
        ]);
    }
}
