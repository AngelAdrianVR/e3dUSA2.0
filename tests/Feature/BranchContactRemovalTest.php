<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Contact;
use App\Models\DesignAuthorization;
use App\Models\DesignCategory;
use App\Models\DesignOrder;
use App\Models\Sale;
use App\Models\SampleTracking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BranchContactRemovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Notification::fake();
        Storage::fake('public');
    }

    public function test_editing_a_client_reassigns_referenced_documents_before_removing_a_contact(): void
    {
        [$user, $branch, $contacts] = $this->makeBranchWithContacts();

        [, , $finance] = $contacts;
        $designOrder = $this->makeDesignOrder($branch, $finance, $user);
        $authorization = $this->makeDesignAuthorization($branch, $finance, $designOrder);
        $sale = $this->makeSale($branch, $finance, $user);
        $sampleTracking = $this->makeSampleTracking($branch, $finance, $user);

        $this->actingAs($user)
            ->put(route('branches.update', $branch), $this->branchPayload($branch, [$contacts[0], $contacts[1]]))
            ->assertSessionHasNoErrors();

        $primary = $contacts[0]->fresh();

        $this->assertNull(Contact::find($finance->id));
        $this->assertSame($primary->id, $designOrder->fresh()->contact_id);
        $this->assertSame($primary->id, $authorization->fresh()->contact_id);
        $this->assertSame($primary->id, $sale->fresh()->contact_id);
        $this->assertSame($primary->id, $sampleTracking->fresh()->contact_id);
    }

    public function test_deleting_a_single_contact_reassigns_its_orders_to_the_primary_contact(): void
    {
        [$user, $branch, $contacts] = $this->makeBranchWithContacts();

        [, , $finance] = $contacts;
        $designOrder = $this->makeDesignOrder($branch, $finance, $user);

        $this->actingAs($user)
            ->delete(route('contacts.destroy', $finance))
            ->assertSessionHasNoErrors();

        $this->assertNull(Contact::find($finance->id));
        $this->assertSame($contacts[0]->id, $designOrder->fresh()->contact_id);
    }

    /**
     * @return array{0: User, 1: Branch, 2: array{0: Contact, 1: Contact, 2: Contact}}
     */
    private function makeBranchWithContacts(): array
    {
        $user = User::factory()->create();

        $branch = Branch::create([
            'name' => 'Cliente de prueba',
            'rfc' => 'ABC010101AB1',
            'business_name' => 'Cliente de prueba SA',
            'status' => 'Cliente',
            'password' => bcrypt('password'),
        ]);

        $commercial = $branch->contacts()->create(['name' => 'Comercial', 'area' => 'Comercial', 'is_primary' => true]);
        $payments = $branch->contacts()->create(['name' => 'Pagos', 'area' => 'Pagos']);
        $finance = $branch->contacts()->create(['name' => 'Finanzas', 'area' => 'Finanzas']);

        return [$user, $branch, [$commercial, $payments, $finance]];
    }

    private function branchPayload(Branch $branch, array $contacts): array
    {
        return [
            'name' => $branch->name,
            'rfc' => $branch->rfc,
            'business_name' => $branch->business_name,
            'status' => 'Cliente',
            'contacts' => [
                [
                    'id' => $contacts[0]->id,
                    'name' => $contacts[0]->name,
                    'area' => 'Comercial',
                    'charge' => 'Compras',
                    'phone' => '5550000001',
                    'email' => 'comercial@example.com',
                ],
                [
                    'id' => $contacts[1]->id,
                    'name' => $contacts[1]->name,
                    'area' => 'Pagos',
                    'charge' => 'Pagos',
                    'phone' => '5550000002',
                    'email' => 'pagos@example.com',
                ],
            ],
        ];
    }

    private function makeDesignOrder(Branch $branch, Contact $contact, User $user): DesignOrder
    {
        $category = DesignCategory::create(['name' => 'Emblemas', 'complexity' => 'Simple']);

        return DesignOrder::create([
            'order_title' => 'Orden de prueba',
            'specifications' => 'Especificaciones de prueba',
            'requester_id' => $user->id,
            'design_category_id' => $category->id,
            'branch_id' => $branch->id,
            'contact_id' => $contact->id,
        ]);
    }

    private function makeDesignAuthorization(Branch $branch, Contact $contact, DesignOrder $designOrder): DesignAuthorization
    {
        return DesignAuthorization::create([
            'design_order_id' => $designOrder->id,
            'product_name' => 'Emblema de prueba',
            'seller_id' => $designOrder->requester_id,
            'branch_id' => $branch->id,
            'contact_id' => $contact->id,
        ]);
    }

    private function makeSale(Branch $branch, Contact $contact, User $user): Sale
    {
        return Sale::create([
            'branch_id' => $branch->id,
            'contact_id' => $contact->id,
            'user_id' => $user->id,
            'status' => 'Autorizada',
            'type' => 'venta',
            'total_amount' => 100,
        ]);
    }

    private function makeSampleTracking(Branch $branch, Contact $contact, User $user): SampleTracking
    {
        return SampleTracking::create([
            'branch_id' => $branch->id,
            'contact_id' => $contact->id,
            'requester_user_id' => $user->id,
        ]);
    }
}
