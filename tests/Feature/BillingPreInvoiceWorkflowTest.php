<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\InvoiceCancellationRequest;
use App\Models\Sale;
use App\Models\SaleInvoiceDocument;
use App\Models\User;
use App\Notifications\BillingNotification;
use App\Notifications\SaleBillingUpdateNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BillingPreInvoiceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Notification::fake();
        Storage::fake('public');

        Permission::findOrCreate('Ver facturas', 'web');
        Permission::findOrCreate('Crear facturas', 'web');
        Permission::findOrCreate('Editar ordenes de venta', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_requesting_changes_requires_reason_and_evidence(): void
    {
        [$sale, $document, $seller] = $this->makeSaleWithPreInvoice();
        $this->attachPreInvoiceFile($sale, $document->folio);

        $this->actingAs($seller)
            ->post(route('sales.invoice-document-review', [$sale, $document]), ['action' => 'request_changes'])
            ->assertSessionHasErrors(['reason', 'evidence']);

        $this->assertNull($document->fresh()->status);
    }

    public function test_review_requires_pre_invoice_files(): void
    {
        [$sale, $document, $seller] = $this->makeSaleWithPreInvoice();

        $this->actingAs($seller)
            ->post(route('sales.invoice-document-review', [$sale, $document]), ['action' => 'accept'])
            ->assertSessionHasErrors(['pre_invoice']);

        $this->assertNull($document->fresh()->status);
    }

    public function test_accepting_a_pre_invoice_enables_stamping_request_and_notifies_billing_users(): void
    {
        [$sale, $document, $seller] = $this->makeSaleWithPreInvoice();
        $this->attachPreInvoiceFile($sale, $document->folio);
        $otherBilling = $this->makeBillingUser();

        $this->actingAs($seller)
            ->post(route('sales.invoice-document-review', [$sale, $document]), ['action' => 'accept'])
            ->assertSessionHasNoErrors();

        $this->assertSame(SaleInvoiceDocument::STATUS_ACCEPTED, $document->fresh()->status);
        Notification::assertSentTo($otherBilling, BillingNotification::class);
        Notification::assertNotSentTo($seller, BillingNotification::class);

        $this->actingAs($seller)
            ->post(route('sales.invoice-document-review', [$sale, $document]), ['action' => 'request_stamping'])
            ->assertSessionHasNoErrors();

        $this->assertSame(SaleInvoiceDocument::STATUS_STAMPING_REQUESTED, $document->fresh()->status);
        $this->assertSame('Pendiente Timbrado', $sale->fresh()->billing_status);
        $this->assertNotNull($document->fresh()->stamping_requested_at);
    }

    public function test_requesting_changes_stores_the_reason_and_evidence_for_that_folio(): void
    {
        [$sale, $document, $seller] = $this->makeSaleWithPreInvoice();
        $this->attachPreInvoiceFile($sale, $document->folio);

        $this->actingAs($seller)
            ->post(route('sales.invoice-document-review', [$sale, $document]), [
                'action' => 'request_changes',
                'reason' => 'El cliente pide corregir el RFC y el uso de CFDI.',
                'evidence' => UploadedFile::fake()->createWithContent('evidencia.png', base64_decode(self::PNG)),
            ])
            ->assertSessionHasNoErrors();

        $document->refresh();
        $this->assertSame(SaleInvoiceDocument::STATUS_CHANGES_REQUESTED, $document->status);
        $this->assertStringContainsString('RFC', $document->review_reason);

        $evidence = $sale->fresh()->getMedia('pre_invoice_review_evidence');
        $this->assertCount(1, $evidence);
        $this->assertSame($document->folio, $evidence->first()->custom_properties['folio']);
    }

    public function test_pre_invoice_upload_does_not_complete_flow_but_stamped_invoice_upload_does(): void
    {
        [$sale, $document, $seller] = $this->makeSaleWithPreInvoice();
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->post(route('sales.invoice-media', $sale), [
                'invoice_kind' => 'pre_invoice',
                'document_id' => $document->id,
                'pre_invoice_pdf' => [UploadedFile::fake()->create('prefactura.pdf', 100, 'application/pdf')],
            ])
            ->assertSessionHasNoErrors();

        // Subir archivos a la pre-factura no cierra el flujo: todavía se puede aceptar.
        $this->assertFalse($sale->fresh()->hasUploadedStampedInvoiceFile());

        $invoice = $sale->invoiceDocuments()->create([
            'type' => SaleInvoiceDocument::TYPE_INVOICE,
            'folio' => 'F-200',
        ]);

        $this->actingAs($billing)
            ->post(route('sales.invoice-media', $sale), [
                'invoice_kind' => 'invoice',
                'document_id' => $invoice->id,
                'invoice_pdf' => [UploadedFile::fake()->create('factura.pdf', 100, 'application/pdf')],
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue($sale->fresh()->hasUploadedStampedInvoiceFile());
    }

    public function test_review_actions_are_blocked_when_the_stamped_invoice_file_is_uploaded(): void
    {
        [$sale, $document, $seller] = $this->makeSaleWithPreInvoice();
        $this->attachPreInvoiceFile($sale, $document->folio);
        $billing = $this->makeBillingUser();

        $invoice = $sale->invoiceDocuments()->create([
            'type' => SaleInvoiceDocument::TYPE_INVOICE,
            'folio' => 'F-200',
        ]);

        $this->actingAs($billing)
            ->post(route('sales.invoice-media', $sale), [
                'invoice_kind' => 'invoice',
                'document_id' => $invoice->id,
                'invoice_pdf' => [UploadedFile::fake()->create('factura.pdf', 100, 'application/pdf')],
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($seller)
            ->post(route('sales.invoice-document-review', [$sale, $document]), [
                'action' => 'request_changes',
                'reason' => 'Cambio solicitado después del timbrado.',
                'evidence' => UploadedFile::fake()->createWithContent('evidencia.png', base64_decode(self::PNG)),
            ])
            ->assertSessionHasErrors(['pre_invoice']);

        $this->assertNull($document->fresh()->status);
    }

    public function test_uploading_an_updated_pre_invoice_links_it_to_the_selected_folio_and_notifies_the_seller(): void
    {
        $seller = User::factory()->create();
        $seller->givePermissionTo('Editar ordenes de venta');
        [$sale, $document] = $this->makeSaleWithPreInvoice($seller);
        $document->update([
            'status' => SaleInvoiceDocument::STATUS_REJECTED,
            'review_reason' => 'Motivo anterior',
        ]);
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->post(route('sales.invoice-media', $sale), [
                'invoice_kind' => 'pre_invoice',
                'document_id' => $document->id,
                'pre_invoice_pdf' => [UploadedFile::fake()->create('prefactura.pdf', 100, 'application/pdf')],
            ])
            ->assertSessionHasNoErrors();

        $document->refresh();
        $this->assertNull($document->status);
        $this->assertNull($document->review_reason);

        $media = $sale->fresh()->getMedia('pre_invoice_pdf');
        $this->assertCount(1, $media);
        $this->assertSame($document->folio, $media->first()->custom_properties['folio']);

        // La notificación debe indicar el tipo de archivo y llevar a la pestaña fiscal.
        Notification::assertSentTo($seller, SaleBillingUpdateNotification::class, function ($notification) {
            $data = $notification->toArray($notification);

            return str_contains($data['url'], 'tab=fiscal')
                && str_contains($data['message'], 'PDF')
                && ! str_contains($data['message'], 'XML');
        });
    }

    private function makeSaleWithPreInvoice(?User $seller = null): array
    {
        $seller ??= User::factory()->create();
        $seller->givePermissionTo('Editar ordenes de venta');

        $branch = Branch::create([
            'name' => 'Sucursal de prueba',
            'password' => bcrypt('password'),
            'status' => 'Cliente',
        ]);

        $sale = Sale::create([
            'branch_id' => $branch->id,
            'user_id' => $seller->id,
            'status' => 'Autorizada',
            'type' => 'venta',
            'total_amount' => 100,
            'billing_status' => 'Pre-facturada',
            'pre_invoice_folio' => 'PF-100',
        ]);

        $sale->syncInvoiceDocuments();

        return [$sale, $sale->invoiceDocuments()->firstOrFail(), $seller];
    }

    public function test_saving_folios_creates_one_document_per_folio(): void
    {
        $sale = $this->makeSaleWithPreInvoice()[0];
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->put(route('billing.update-folios', $sale), [
                'pre_invoice_folio' => 'PF-100, PF-101',
                'stamped_invoice_folio' => 'F-900',
            ])
            ->assertSessionHasNoErrors();

        $documents = $sale->fresh()->invoiceDocuments()->get();

        $this->assertEqualsCanonicalizing(
            ['PF-100', 'PF-101'],
            $documents->where('type', SaleInvoiceDocument::TYPE_PRE_INVOICE)->pluck('folio')->all()
        );
        $this->assertSame(
            ['F-900'],
            $documents->where('type', SaleInvoiceDocument::TYPE_INVOICE)->pluck('folio')->values()->all()
        );
    }

    public function test_registering_an_invoice_document_links_it_to_its_pre_invoice(): void
    {
        [$sale, $document] = $this->makeSaleWithPreInvoice();
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->post(route('billing.invoice-documents.store', $sale), [
                'folio' => 'F-200',
                'pre_invoice_document_id' => $document->id,
            ])
            ->assertSessionHasNoErrors();

        $invoice = $sale->fresh()->invoiceDocuments()
            ->where('type', SaleInvoiceDocument::TYPE_INVOICE)
            ->where('folio', 'F-200')
            ->firstOrFail();

        $this->assertSame($document->id, $invoice->pre_invoice_document_id);
        $this->assertSame('F-200', $sale->fresh()->stamped_invoice_folio);
        $this->assertSame('Timbrada', $sale->fresh()->billing_status);
    }

    public function test_registering_an_unrelated_invoice_document_leaves_it_without_pre_invoice(): void
    {
        [$sale] = $this->makeSaleWithPreInvoice();
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->post(route('billing.invoice-documents.store', $sale), ['folio' => 'F-300'])
            ->assertSessionHasNoErrors();

        $invoice = $sale->fresh()->invoiceDocuments()
            ->where('type', SaleInvoiceDocument::TYPE_INVOICE)
            ->where('folio', 'F-300')
            ->firstOrFail();

        $this->assertNull($invoice->pre_invoice_document_id);
        $this->assertTrue($invoice->is_independent);
    }

    public function test_only_one_file_per_folio_is_allowed_when_multiple_files_setting_is_disabled(): void
    {
        \App\Models\Setting::set(\App\Models\Setting::ALLOW_MULTIPLE_INVOICE_FILES, '0');

        [$sale, $document] = $this->makeSaleWithPreInvoice();
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->post(route('sales.invoice-media', $sale), [
                'invoice_kind' => 'pre_invoice',
                'document_id' => $document->id,
                'pre_invoice_pdf' => [
                    UploadedFile::fake()->create('uno.pdf', 50, 'application/pdf'),
                    UploadedFile::fake()->create('dos.pdf', 50, 'application/pdf'),
                ],
            ])
            ->assertSessionHasErrors(['invoice_files']);

        $this->assertCount(0, $sale->fresh()->getMedia('pre_invoice_pdf'));

        $this->actingAs($billing)
            ->post(route('sales.invoice-media', $sale), [
                'invoice_kind' => 'pre_invoice',
                'document_id' => $document->id,
                'pre_invoice_pdf' => [UploadedFile::fake()->create('uno.pdf', 50, 'application/pdf')],
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($billing)
            ->post(route('sales.invoice-media', $sale), [
                'invoice_kind' => 'pre_invoice',
                'document_id' => $document->id,
                'pre_invoice_pdf' => [UploadedFile::fake()->create('tres.pdf', 50, 'application/pdf')],
            ])
            ->assertSessionHasErrors(['invoice_files']);

        $this->assertCount(1, $sale->fresh()->getMedia('pre_invoice_pdf'));
    }

    public function test_saving_folios_keeps_the_link_between_pre_invoice_and_invoice(): void
    {
        [$sale, $document] = $this->makeSaleWithPreInvoice();
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->post(route('billing.invoice-documents.store', $sale), [
                'folio' => 'F-200',
                'pre_invoice_document_id' => $document->id,
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($billing)
            ->put(route('billing.update-folios', $sale), [
                'pre_invoice_folio' => 'PF-100',
                'stamped_invoice_folio' => 'F-200',
            ])
            ->assertSessionHasNoErrors();

        $invoice = $sale->fresh()->invoiceDocuments()
            ->where('type', SaleInvoiceDocument::TYPE_INVOICE)
            ->where('folio', 'F-200')
            ->firstOrFail();

        $this->assertSame($document->id, $invoice->pre_invoice_document_id);
    }

    public function test_deleting_a_pre_invoice_folio_removes_files_and_unlinks_its_invoice(): void
    {
        [$sale, $document] = $this->makeSaleWithPreInvoice();
        $this->attachPreInvoiceFile($sale, $document->folio);
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->post(route('billing.invoice-documents.store', $sale), [
                'folio' => 'F-200',
                'pre_invoice_document_id' => $document->id,
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($billing)
            ->delete(route('billing.invoice-documents.destroy', [$sale, $document]))
            ->assertSessionHasNoErrors();

        $sale->refresh();
        $this->assertNull($sale->pre_invoice_folio);
        $this->assertCount(0, $sale->getMedia('pre_invoice_pdf'));
        $this->assertNull($sale->invoiceDocuments()->where('type', SaleInvoiceDocument::TYPE_PRE_INVOICE)->first());

        $invoice = $sale->invoiceDocuments()->where('folio', 'F-200')->firstOrFail();
        $this->assertNull($invoice->pre_invoice_document_id);
        $this->assertTrue($invoice->is_independent);
        $this->assertSame('Timbrada', $sale->billing_status);
    }

    public function test_deleting_an_invoice_folio_updates_the_stamped_folios_and_billing_status(): void
    {
        [$sale, $document] = $this->makeSaleWithPreInvoice();
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->post(route('billing.invoice-documents.store', $sale), [
                'folio' => 'F-200',
                'pre_invoice_document_id' => $document->id,
            ])
            ->assertSessionHasNoErrors();

        $invoice = $sale->fresh()->invoiceDocuments()->where('folio', 'F-200')->firstOrFail();
        $sale->addMedia(UploadedFile::fake()->create('factura.pdf', 50, 'application/pdf'))
            ->withCustomProperties(['folio' => 'F-200', 'document_type' => SaleInvoiceDocument::TYPE_INVOICE])
            ->toMediaCollection('invoice_pdf');

        $this->actingAs($billing)
            ->delete(route('billing.invoice-documents.destroy', [$sale, $invoice]))
            ->assertSessionHasNoErrors();

        $sale->refresh();
        $this->assertNull($sale->stamped_invoice_folio);
        $this->assertCount(0, $sale->getMedia('invoice_pdf'));
        $this->assertSame('Pre-facturada', $sale->billing_status);
    }

    public function test_deleting_a_folio_requires_the_create_invoices_permission(): void
    {
        [$sale, $document] = $this->makeSaleWithPreInvoice();

        $this->actingAs(User::factory()->create())
            ->delete(route('billing.invoice-documents.destroy', [$sale, $document]))
            ->assertForbidden();
    }

    public function test_deleting_a_folio_rejects_a_mismatched_type(): void
    {
        [$sale, $document] = $this->makeSaleWithPreInvoice();
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->delete(route('billing.invoice-documents.destroy', [$sale, $document]), ['type' => 'invoice'])
            ->assertStatus(422);

        $this->assertNotNull($document->fresh());
        $this->assertSame('PF-100', $sale->fresh()->pre_invoice_folio);
    }

    public function test_saving_folios_never_deletes_existing_documents(): void
    {
        [$sale, $document] = $this->makeSaleWithPreInvoice();
        $billing = $this->makeBillingUser();

        $invoice = $sale->addInvoiceDocument('F-200', $document);

        // Se envía el formulario sin folios (por ejemplo, tras un estado desfasado).
        $this->actingAs($billing)
            ->put(route('billing.update-folios', $sale), [
                'pre_invoice_folio' => '',
                'stamped_invoice_folio' => '',
            ])
            ->assertSessionHasNoErrors();

        $sale->refresh();
        $this->assertSame('PF-100', $sale->pre_invoice_folio);
        $this->assertSame('F-200', $sale->stamped_invoice_folio);
        $this->assertNotNull($document->fresh());
        $this->assertNotNull($invoice->fresh());
    }

    public function test_requesting_invoice_cancellation_notifies_billing_and_stores_evidence(): void
    {
        [$sale, , $seller] = $this->makeSaleWithPreInvoice();
        $invoice = $sale->invoiceDocuments()->create([
            'type' => SaleInvoiceDocument::TYPE_INVOICE,
            'folio' => 'F-OLD',
        ]);
        $billing = $this->makeBillingUser();

        $this->actingAs($seller)
            ->post(route('sales.invoice-cancellation-requests.store', $sale), [
                'document_id' => $invoice->id,
                'cte' => 'CTE-123',
                'replacement_folio' => 'F-NEW',
                'reason_code' => 'FP',
                'notes' => 'El cliente cambió de PPD a PUE.',
                'evidence' => UploadedFile::fake()->createWithContent('evidencia.png', base64_decode(self::PNG)),
            ])
            ->assertSessionHasNoErrors();

        $cancellation = InvoiceCancellationRequest::firstOrFail();

        $this->assertSame('F-OLD', $cancellation->folio);
        $this->assertSame(InvoiceCancellationRequest::STATUS_PENDING, $cancellation->status);
        $this->assertSame('Cambio de forma de pago PUE o PPD', $cancellation->reason_label);
        $this->assertCount(1, $cancellation->getMedia('request_evidence'));

        Notification::assertSentTo($billing, BillingNotification::class, function ($notification) {
            $data = $notification->toArray($notification);

            return str_contains($data['message'], 'CANCELACIÓN')
                && str_contains($data['message'], 'F-OLD');
        });
        Notification::assertNotSentTo($seller, BillingNotification::class);
    }

    public function test_cancellation_request_requires_a_stamped_invoice_of_the_sale(): void
    {
        [$sale, $preInvoice, $seller] = $this->makeSaleWithPreInvoice();

        $this->actingAs($seller)
            ->post(route('sales.invoice-cancellation-requests.store', $sale), [
                'document_id' => $preInvoice->id,
                'cte' => 'CTE-123',
                'replacement_folio' => 'F-NEW',
                'reason_code' => 'CU',
                'evidence' => UploadedFile::fake()->createWithContent('evidencia.png', base64_decode(self::PNG)),
            ])
            ->assertSessionHasErrors(['document_id']);

        $this->assertSame(0, InvoiceCancellationRequest::count());
    }

    public function test_completing_a_cancellation_uploads_replacement_invoice_and_notifies_seller(): void
    {
        [$sale, $preInvoice, $seller] = $this->makeSaleWithPreInvoice();
        $invoice = $sale->invoiceDocuments()->create([
            'type' => SaleInvoiceDocument::TYPE_INVOICE,
            'folio' => 'F-OLD',
            'pre_invoice_document_id' => $preInvoice->id,
        ]);

        $this->actingAs($seller)
            ->post(route('sales.invoice-cancellation-requests.store', $sale), [
                'document_id' => $invoice->id,
                'cte' => 'CTE-123',
                'replacement_folio' => 'F-NEW',
                'reason_code' => 'RS',
                'evidence' => UploadedFile::fake()->createWithContent('evidencia.png', base64_decode(self::PNG)),
            ])
            ->assertSessionHasNoErrors();

        $cancellation = InvoiceCancellationRequest::firstOrFail();
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->post(route('billing.invoice-cancellation-requests.complete', [$sale, $cancellation]), [
                'replacement_pdf' => [UploadedFile::fake()->create('factura.pdf', 50, 'application/pdf')],
                'replacement_xml' => [UploadedFile::fake()->create('factura.xml', 20, 'text/xml')],
                'cancellation_evidence' => [
                    UploadedFile::fake()->createWithContent('acuse1.png', base64_decode(self::PNG)),
                    UploadedFile::fake()->createWithContent('acuse2.png', base64_decode(self::PNG)),
                ],
                'processing_notes' => 'Cancelada ante el SAT.',
            ])
            ->assertSessionHasNoErrors();

        $cancellation->refresh();
        $this->assertSame(InvoiceCancellationRequest::STATUS_COMPLETED, $cancellation->status);
        $this->assertNotNull($cancellation->processed_at);
        $this->assertCount(2, $cancellation->getMedia('cancellation_evidence'));

        $this->assertSame(SaleInvoiceDocument::STATUS_CANCELLED, $invoice->fresh()->status);

        $replacement = $sale->invoiceDocuments()->where('folio', 'F-NEW')->firstOrFail();
        $this->assertSame($preInvoice->id, $replacement->pre_invoice_document_id);

        $sale->refresh();
        // La factura cancelada ya no es la vigente: solo queda el folio sustituto.
        $this->assertSame('F-NEW', $sale->stamped_invoice_folio);
        $this->assertNotNull($invoice->fresh());
        $this->assertCount(1, $sale->getMedia('invoice_pdf'));
        $this->assertCount(1, $sale->getMedia('invoice_xml'));

        Notification::assertSentTo($seller, SaleBillingUpdateNotification::class, function ($notification) {
            $data = $notification->toArray($notification);

            return str_contains($data['message'], 'CANCELADA')
                && str_contains($data['message'], 'F-NEW');
        });
    }

    private function attachPreInvoiceFile(Sale $sale, string $folio): void
    {
        $sale->addMedia(UploadedFile::fake()->create('prefactura.pdf', 50, 'application/pdf'))
            ->withCustomProperties(['folio' => $folio, 'document_type' => SaleInvoiceDocument::TYPE_PRE_INVOICE])
            ->toMediaCollection('pre_invoice_pdf');
    }

    private function makeBillingUser(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo('Ver facturas', 'Crear facturas');

        return $user;
    }
}
