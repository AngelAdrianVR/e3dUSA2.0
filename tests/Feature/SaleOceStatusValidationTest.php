<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SaleOceStatusValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    public function test_creating_a_sale_requires_the_oce_status(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('sales.store'), ['type' => 'venta'])
            ->assertSessionHasErrors(['oce_status']);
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

    private function makeSale(): Sale
    {
        $branch = Branch::create([
            'name' => 'Sucursal de prueba',
            'password' => bcrypt('password'),
            'status' => 'Cliente',
        ]);

        return Sale::create([
            'branch_id' => $branch->id,
            'user_id' => User::factory()->create()->id,
            'status' => 'Autorizada',
            'type' => 'venta',
            'total_amount' => 100,
        ]);
    }
}
