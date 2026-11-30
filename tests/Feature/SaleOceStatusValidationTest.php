<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SaleOceStatusValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('public');
    }

    public function test_creating_a_sale_requires_the_oce_status(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('sales.store'), ['type' => 'venta'])
            ->assertSessionHasErrors(['oce_status']);
    }

    public function test_creating_a_sale_with_an_oce_file_does_not_require_the_oce_status(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('sales.store'), [
                'type' => 'venta',
                'oce_status' => 'EN ESPERA DE OC',
                'oce_media' => [UploadedFile::fake()->create('oc.pdf', 100, 'application/pdf')],
            ])
            ->assertSessionDoesntHaveErrors(['oce_status']);
    }

    public function test_updating_a_sale_requires_the_oce_status(): void
    {
        $sale = $this->makeSale();

        $this->actingAs(User::factory()->create())
            ->put(route('sales.update', $sale), [
                'type' => 'venta',
                'is_high_priority' => false,
                'oce_status' => '',
            ])
            ->assertSessionHasErrors(['oce_status']);
    }

    public function test_oc_cargado_is_not_valid_without_an_oce_file(): void
    {
        $sale = $this->makeSale();

        $this->actingAs(User::factory()->create())
            ->put(route('sales.update', $sale), [
                'type' => 'venta',
                'is_high_priority' => false,
                'oce_status' => 'OC CARGADO',
            ])
            ->assertSessionHasErrors(['oce_status']);
    }

    public function test_updating_a_sale_with_an_oce_file_does_not_require_the_oce_status(): void
    {
        $sale = $this->makeSale();
        $sale->update(['oce_status' => 'ENTREGA OC VS FACTURA']);

        $sale->addMedia(UploadedFile::fake()->create('oc.pdf', 100, 'application/pdf'))
            ->toMediaCollection('oce_media');

        $this->actingAs(User::factory()->create())
            ->put(route('sales.update', $sale), [
                'type' => 'venta',
                'is_high_priority' => false,
                'oce_status' => 'ENTREGA OC VS FACTURA',
            ])
            ->assertSessionDoesntHaveErrors(['oce_status']);
    }

    public function test_uploading_an_oce_from_the_sale_details_marks_it_as_loaded(): void
    {
        foreach (['EN ESPERA DE OC', 'ENTREGA OC VS FACTURA'] as $index => $status) {
            $owner = User::factory()->create();
            $sale = $this->makeSale($owner);
            $sale->update(['oce_status' => $status]);

            $this->actingAs($owner)
                ->post(route('sales.oce-media', $sale), [
                    'oce_media' => [UploadedFile::fake()->create("oc-{$index}.pdf", 100, 'application/pdf')],
                ])
                ->assertSessionHasNoErrors();

            $this->assertSame('OC CARGADO', $sale->fresh()->oce_status);
        }
    }

    private function makeSale(?User $owner = null): Sale
    {
        $owner ??= User::factory()->create();

        $branch = Branch::create([
            'name' => 'Sucursal de prueba',
            'password' => bcrypt('password'),
            'status' => 'Cliente',
        ]);

        return Sale::create([
            'branch_id' => $branch->id,
            'user_id' => $owner->id,
            'status' => 'Autorizada',
            'type' => 'venta',
            'total_amount' => 100,
        ]);
    }
}
