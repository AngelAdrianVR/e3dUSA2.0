<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Sale;
use App\Models\SampleTracking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SampleTrackingReleaseLockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        Permission::findOrCreate('Liberar edición de seguimientos de muestra', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_releasing_the_lock_requires_the_specific_permission(): void
    {
        [$tracking, $sale] = $this->makeTrackingWithSale();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('sample-trackings.release-lock', $tracking))
            ->assertForbidden();

        $this->assertDatabaseHas('sales', ['id' => $sale->id]);
        $this->assertSame($sale->id, $tracking->fresh()->sale_id);
    }

    public function test_releasing_the_lock_deletes_the_linked_sale_and_allows_editing(): void
    {
        [$tracking, $sale] = $this->makeTrackingWithSale();
        $user = User::factory()->create();
        $user->givePermissionTo('Liberar edición de seguimientos de muestra');

        // Antes de quitar el candado la edición está bloqueada.
        $this->actingAs($user)
            ->get(route('sample-trackings.edit', $tracking))
            ->assertRedirect(route('sample-trackings.show', $tracking));

        $this->actingAs($user)
            ->post(route('sample-trackings.release-lock', $tracking))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sales', ['id' => $sale->id]);

        $tracking->refresh();
        $this->assertNull($tracking->sale_id);
        $this->assertNotNull($tracking->edition_unlocked_at);
        $this->assertNotNull($tracking->authorized_at);

        $this->actingAs($user)
            ->get(route('sample-trackings.edit', $tracking))
            ->assertOk();
    }

    private function makeTrackingWithSale(): array
    {
        $requester = User::factory()->create();
        $branch = Branch::create([
            'name' => 'Sucursal de prueba',
            'password' => bcrypt('password'),
            'status' => 'Cliente',
        ]);

        $sale = Sale::unguarded(fn () => Sale::create([
            'branch_id' => $branch->id,
            'user_id' => $requester->id,
            'type' => 'muestra',
            'status' => 'Autorizado',
            'total_amount' => 0,
        ]));

        $tracking = SampleTracking::create([
            'name' => 'Muestra de prueba',
            'status' => 'Autorizado',
            'branch_id' => $branch->id,
            'requester_user_id' => $requester->id,
            'sale_id' => $sale->id,
            'will_be_returned' => false,
            'authorized_at' => now(),
        ]);

        return [$tracking, $sale];
    }
}
