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
            ->post(route('sales.invoice-document-review', [$sale, $document]), [
                'action' => 'accept',
                'evidence' => [UploadedFile::fake()->createWithContent('evidencia.png', base64_decode(self::PNG))],
            ])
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

        // La evidencia de la aceptación se conserva al solicitar el timbrado.
        $this->assertCount(1, $sale->fresh()->getMedia('pre_invoice_review_evidence'));
    }

    public function test_accepting_a_pre_invoice_requires_at_least_one_evidence_image(): void
    {
        [$sale, $document, $seller] = $this->makeSaleWithPreInvoice();
        $this->attachPreInvoiceFile($sale, $document->folio);

        $this->actingAs($seller)
            ->post(route('sales.invoice-document-review', [$sale, $document]), ['action' => 'accept'])
            ->assertSessionHasErrors(['evidence']);

        $this->assertNull($document->fresh()->status);
    }

    public function test_accepting_a_pre_invoice_stores_up_to_two_evidence_images(): void
    {
        [$sale, $document, $seller] = $this->makeSaleWithPreInvoice();
        $this->attachPreInvoiceFile($sale, $document->folio);

        $this->actingAs($seller)
            ->post(route('sales.invoice-document-review', [$sale, $document]), [
                'action' => 'accept',
                'evidence' => [
                    UploadedFile::fake()->createWithContent('evidencia-1.png', base64_decode(self::PNG)),
                    UploadedFile::fake()->createWithContent('evidencia-2.png', base64_decode(self::PNG)),
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(SaleInvoiceDocument::STATUS_ACCEPTED, $document->fresh()->status);
        $this->assertCount(2, $sale->fresh()->getMedia('pre_invoice_review_evidence'));
    }

    public function test_accepting_a_pre_invoice_rejects_more_than_two_evidence_images(): void
    {
        [$sale, $document, $seller] = $this->makeSaleWithPreInvoice();
        $this->attachPreInvoiceFile($sale, $document->folio);

        $this->actingAs($seller)
            ->post(route('sales.invoice-document-review', [$sale, $document]), [
                'action' => 'accept',
                'evidence' => [
                    UploadedFile::fake()->createWithContent('evidencia-1.png', base64_decode(self::PNG)),
                    UploadedFile::fake()->createWithContent('evidencia-2.png', base64_decode(self::PNG)),
                    UploadedFile::fake()->createWithContent('evidencia-3.png', base64_decode(self::PNG)),
                ],
            ])
            ->assertSessionHasErrors(['evidence']);

        $this->assertNull($document->fresh()->status);
    }

    public function test_seller_can_confirm_a_stamped_invoice_was_delivered_and_correct(): void
    {
        [$sale, $preInvoice, $seller] = $this->makeSaleWithPreInvoice();

        $invoice = $sale->addInvoiceDocument('F-200', $preInvoice);
        $sale->addMedia(UploadedFile::fake()->create('factura.pdf', 50, 'application/pdf'))
            ->withCustomProperties(['folio' => 'F-200', 'document_type' => SaleInvoiceDocument::TYPE_INVOICE])
            ->toMediaCollection('invoice_pdf');

        $this->actingAs($seller)
            ->post(route('sales.invoice-document-delivery-review', [$sale, $invoice]))
            ->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertNotNull($invoice->delivery_reviewed_at);
        $this->assertSame($seller->name, $invoice->delivery_reviewed_by_name);
    }

    public function test_uploading_new_stamped_invoice_files_resets_the_delivery_confirmation(): void
    {
        [$sale, $preInvoice, $seller] = $this->makeSaleWithPreInvoice();
        $billing = $this->makeBillingUser();

        $invoice = $sale->addInvoiceDocument('F-200', $preInvoice);
        $invoice->update([
            'delivery_reviewed_at' => now(),
            'delivery_reviewed_by_name' => $seller->name,
        ]);

        $this->actingAs($billing)
            ->post(route('sales.invoice-media', $sale), [
                'invoice_kind' => 'invoice',
                'document_id' => $invoice->id,
                'invoice_pdf' => [UploadedFile::fake()->create('factura.pdf', 100, 'application/pdf')],
            ])
            ->assertSessionHasNoErrors();

        $this->assertNull($invoice->fresh()->delivery_reviewed_at);
        $this->assertNull($invoice->fresh()->delivery_reviewed_by_name);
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

    public function test_seller_can_edit_a_change_request_without_uploading_new_evidence(): void
    {
        [$sale, $document, $seller] = $this->makeSaleWithPreInvoice();
        $this->attachPreInvoiceFile($sale, $document->folio);

        $this->actingAs($seller)
            ->post(route('sales.invoice-document-review', [$sale, $document]), [
                'action' => 'request_changes',
                'reason' => 'Motivo con un error de captura.',
                'evidence' => UploadedFile::fake()->createWithContent('evidencia.png', base64_decode(self::PNG)),
            ])
            ->assertSessionHasNoErrors();

        $this->assertCount(1, $sale->fresh()->getMedia('pre_invoice_review_evidence'));

        // Corregir la solicitud no obliga a volver a adjuntar la evidencia.
        $this->actingAs($seller)
            ->post(route('sales.invoice-document-review', [$sale, $document]), [
                'action' => 'request_changes',
                'reason' => 'Motivo corregido: el cliente pide cambiar el uso de CFDI.',
            ])
            ->assertSessionHasNoErrors();

        $document->refresh();
        $this->assertSame(SaleInvoiceDocument::STATUS_CHANGES_REQUESTED, $document->status);
        $this->assertStringContainsString('corregido', $document->review_reason);
        $this->assertCount(1, $sale->fresh()->getMedia('pre_invoice_review_evidence'));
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
            'pre_invoice_document_id' => $document->id,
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

    public function test_a_pre_invoice_can_be_reviewed_even_when_another_pre_invoice_is_stamped(): void
    {
        [$sale, $document, $seller] = $this->makeSaleWithPreInvoice();
        $this->attachPreInvoiceFile($sale, $document->folio);

        // Segunda pre-factura de la misma orden, con sus propios archivos.
        $sale->update(['pre_invoice_folio' => 'PF-100, PF-101']);
        $sale->syncInvoiceDocuments();
        $second = $sale->invoiceDocuments()->where('folio', 'PF-101')->firstOrFail();
        $this->attachPreInvoiceFile($sale, 'PF-101');

        // La primera pre-factura ya está timbrada y con archivos cargados.
        $document->update(['status' => SaleInvoiceDocument::STATUS_STAMPING_REQUESTED]);
        $sale->addInvoiceDocument('F-100', $document->refresh());
        $sale->addMedia(UploadedFile::fake()->create('factura.pdf', 50, 'application/pdf'))
            ->withCustomProperties(['folio' => 'F-100', 'document_type' => SaleInvoiceDocument::TYPE_INVOICE])
            ->toMediaCollection('invoice_pdf');

        $this->assertTrue($sale->fresh()->hasUploadedStampedInvoiceFileFor($document->refresh()));
        $this->assertFalse($sale->fresh()->hasUploadedStampedInvoiceFileFor($second));

        // La segunda pre-factura conserva su proceso de revisión independiente.
        $this->actingAs($seller)
            ->post(route('sales.invoice-document-review', [$sale, $second]), [
                'action' => 'accept',
                'evidence' => [UploadedFile::fake()->createWithContent('evidencia.png', base64_decode(self::PNG))],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(SaleInvoiceDocument::STATUS_ACCEPTED, $second->fresh()->status);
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

        // Los folios capturados con el selector no pertenecen a ninguna pre-factura.
        $this->assertTrue(
            $documents->where('type', SaleInvoiceDocument::TYPE_INVOICE)->first()->is_independent
        );
    }

    public function test_registering_an_invoice_document_links_it_to_its_pre_invoice(): void
    {
        [$sale, $document] = $this->makeSaleWithPreInvoice();
        $document->update(['status' => SaleInvoiceDocument::STATUS_ACCEPTED]);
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

    public function test_registering_an_invoice_document_links_it_even_when_the_pre_invoice_is_not_accepted(): void
    {
        [$sale, $document] = $this->makeSaleWithPreInvoice();
        $billing = $this->makeBillingUser();

        // El aviso de pre-factura no aceptada ya no bloquea el registro del folio.
        $this->actingAs($billing)
            ->post(route('billing.invoice-documents.store', $sale), [
                'folio' => 'F-200',
                'pre_invoice_document_id' => $document->id,
            ])
            ->assertSessionHasNoErrors();

        $invoice = $sale->fresh()->invoiceDocuments()->where('folio', 'F-200')->firstOrFail();

        $this->assertSame($document->id, $invoice->pre_invoice_document_id);
        $this->assertFalse($invoice->is_independent);

        $document->update([
            'status' => SaleInvoiceDocument::STATUS_STAMPING_REQUESTED,
            'stamping_requested_at' => now(),
        ]);

        $this->actingAs($billing)
            ->post(route('billing.invoice-documents.store', $sale), [
                'folio' => 'F-201',
                'pre_invoice_document_id' => $document->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            $document->id,
            $sale->fresh()->invoiceDocuments()->where('folio', 'F-201')->firstOrFail()->pre_invoice_document_id
        );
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

    public function test_pre_invoice_upload_creates_new_version_and_keeps_previous_when_multiple_files_disabled(): void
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

        // Un archivo nuevo en el mismo folio se guarda como versión adicional.
        $this->actingAs($billing)
            ->post(route('sales.invoice-media', $sale), [
                'invoice_kind' => 'pre_invoice',
                'document_id' => $document->id,
                'pre_invoice_pdf' => [UploadedFile::fake()->create('tres.pdf', 50, 'application/pdf')],
            ])
            ->assertSessionHasNoErrors();

        $this->assertCount(2, $sale->fresh()->getMedia('pre_invoice_pdf'));
        $this->assertCount(2, $document->fresh()->versions()->get());
    }

    public function test_pre_invoice_upload_rejects_xml_files(): void
    {
        [$sale, $document] = $this->makeSaleWithPreInvoice();
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->post(route('sales.invoice-media', $sale), [
                'invoice_kind' => 'pre_invoice',
                'document_id' => $document->id,
                'pre_invoice_pdf' => [UploadedFile::fake()->create('prefactura.pdf', 50, 'application/pdf')],
                'pre_invoice_xml' => [UploadedFile::fake()->create('prefactura.xml', 20, 'text/xml')],
            ])
            ->assertSessionHasErrors(['invoice_files']);

        $this->assertCount(0, $sale->fresh()->getMedia('pre_invoice_pdf'));
        $this->assertCount(0, $sale->fresh()->getMedia('pre_invoice_xml'));
        $this->assertSame(0, $document->fresh()->versions()->count());
    }

    public function test_updating_pre_invoice_preserves_review_and_evidence_per_version(): void
    {
        [$sale, $document, $seller] = $this->makeSaleWithPreInvoice();
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->post(route('sales.invoice-media', $sale), [
                'invoice_kind' => 'pre_invoice',
                'document_id' => $document->id,
                'pre_invoice_pdf' => [UploadedFile::fake()->create('prefactura-v1.pdf', 50, 'application/pdf')],
            ])
            ->assertSessionHasNoErrors();

        $document->refresh();
        $v1 = $document->versions()->firstOrFail();
        $this->assertSame(1, (int) $v1->version_number);

        $this->actingAs($seller)
            ->post(route('sales.invoice-document-review', [$sale, $document]), [
                'action' => 'request_changes',
                'reason' => 'Corregir el RFC del cliente en la pre-factura.',
                'evidence' => [UploadedFile::fake()->createWithContent('evidencia.png', base64_decode(self::PNG))],
            ])
            ->assertSessionHasNoErrors();

        $v1->refresh();
        $this->assertSame(SaleInvoiceDocument::STATUS_CHANGES_REQUESTED, $v1->status);
        $this->assertStringContainsString('RFC', $v1->review_reason);

        $evidence = $sale->fresh()->getMedia('pre_invoice_review_evidence');
        $this->assertCount(1, $evidence);
        $this->assertSame((int) $v1->id, (int) $evidence->first()->custom_properties['version_id']);

        // Facturación sube la pre-factura corregida sin eliminar la anterior.
        $this->actingAs($billing)
            ->post(route('sales.invoice-media', $sale), [
                'invoice_kind' => 'pre_invoice',
                'document_id' => $document->id,
                'pre_invoice_pdf' => [UploadedFile::fake()->create('prefactura-v2.pdf', 50, 'application/pdf')],
            ])
            ->assertSessionHasNoErrors();

        $document->refresh();
        $this->assertNull($document->status);
        $this->assertNull($document->review_reason);

        $versions = $document->versions()->get();
        $this->assertCount(2, $versions);
        $v1 = $versions[0];
        $v2 = $versions[1];

        $this->assertSame(1, (int) $v1->version_number);
        $this->assertSame(2, (int) $v2->version_number);
        $this->assertSame(SaleInvoiceDocument::STATUS_CHANGES_REQUESTED, $v1->status);
        $this->assertStringContainsString('RFC', $v1->review_reason);
        $this->assertNull($v2->status);

        $pdfs = $sale->fresh()->getMedia('pre_invoice_pdf');
        $this->assertCount(2, $pdfs);
        $this->assertCount(1, $pdfs->filter(fn ($file) => (int) ($file->custom_properties['version_id'] ?? 0) === (int) $v1->id));
        $this->assertCount(1, $pdfs->filter(fn ($file) => (int) ($file->custom_properties['version_id'] ?? 0) === (int) $v2->id));

        // La evidencia de la versión anterior se conserva.
        $evidence = $sale->fresh()->getMedia('pre_invoice_review_evidence');
        $this->assertCount(1, $evidence);
        $this->assertSame((int) $v1->id, (int) $evidence->first()->custom_properties['version_id']);
    }

    public function test_saving_folios_keeps_the_link_between_pre_invoice_and_invoice(): void
    {
        [$sale, $document] = $this->makeSaleWithPreInvoice();
        $document->update(['status' => SaleInvoiceDocument::STATUS_ACCEPTED]);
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
        $document->update(['status' => SaleInvoiceDocument::STATUS_ACCEPTED]);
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
        $document->update(['status' => SaleInvoiceDocument::STATUS_ACCEPTED]);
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

    public function test_renaming_a_folio_keeps_its_files_and_updates_the_sale(): void
    {
        [$sale, $document] = $this->makeSaleWithPreInvoice();
        $this->attachPreInvoiceFile($sale, $document->folio);
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->put(route('billing.invoice-documents.update', [$sale, $document]), ['folio' => 'PF-101'])
            ->assertSessionHasNoErrors();

        $this->assertSame('PF-101', $document->fresh()->folio);
        $this->assertSame('PF-101', $sale->fresh()->pre_invoice_folio);

        $media = $sale->fresh()->getMedia('pre_invoice_pdf')->first();
        $this->assertSame('PF-101', $media->custom_properties['folio']);
    }

    public function test_renaming_a_folio_to_an_existing_one_is_rejected(): void
    {
        $sale = $this->makeSaleWithPreInvoice()[0];
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->put(route('billing.update-folios', $sale), ['pre_invoice_folio' => 'PF-100, PF-101'])
            ->assertSessionHasNoErrors();

        $document = $sale->fresh()->invoiceDocuments()->where('folio', 'PF-101')->firstOrFail();

        $this->actingAs($billing)
            ->put(route('billing.invoice-documents.update', [$sale, $document]), ['folio' => 'PF-100'])
            ->assertSessionHasErrors(['folio']);

        $this->assertSame('PF-101', $document->fresh()->folio);
    }

    public function test_opening_details_creates_the_missing_documents_without_assigning_legacy_files(): void
    {
        $sale = $this->makeLegacySale('624E, 625E, 626E', null);

        // Archivos de una carga anterior: quedaron sin folio en las colecciones de factura.
        foreach (['uno.pdf', 'dos.pdf', 'tres.pdf'] as $name) {
            $sale->addMedia(UploadedFile::fake()->create($name, 50, 'application/pdf'))
                ->toMediaCollection('invoice_pdf');
        }

        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->getJson(route('billing.sale-details', $sale))
            ->assertOk()
            ->assertJsonPath('invoice_documents.0.folio', '624E')
            ->assertJsonPath('invoice_documents.2.folio', '626E');

        $documents = $sale->fresh()->invoiceDocuments()->orderBy('id')->get();
        $this->assertSame(['624E', '625E', '626E'], $documents->pluck('folio')->all());
        $this->assertFalse($documents->first()->is_independent);

        // Los archivos no se asignan solos: el usuario los coloca manualmente.
        $media = $sale->fresh()->media()->orderBy('id')->get();
        $this->assertSame('invoice_pdf', $media->first()->collection_name);
        $this->assertEmpty($media->first()->custom_properties['folio'] ?? null);
    }

    public function test_a_legacy_file_can_be_assigned_manually_to_a_folio(): void
    {
        $sale = $this->makeLegacySale('624E, 625E', null);
        $billing = $this->makeBillingUser();

        $media = $sale->addMedia(UploadedFile::fake()->create('factura.pdf', 50, 'application/pdf'))
            ->toMediaCollection('invoice_pdf');

        $this->actingAs($billing)
            ->getJson(route('billing.sale-details', $sale))
            ->assertOk();

        $this->actingAs($billing)
            ->post(route('billing.invoice-media.assign', [$sale, $media->id]), [
                'folio' => '625E',
                'invoice_kind' => SaleInvoiceDocument::TYPE_PRE_INVOICE,
            ])
            ->assertSessionHasNoErrors();

        $media->refresh();
        $this->assertSame('625E', $media->custom_properties['folio']);
        $this->assertSame(SaleInvoiceDocument::TYPE_PRE_INVOICE, $media->custom_properties['document_type']);
        $this->assertSame('pre_invoice_pdf', $media->collection_name);
    }

    private function makeLegacySale(string $preInvoiceFolio, ?string $stampedInvoiceFolio): Sale
    {
        $seller = User::factory()->create();
        $branch = Branch::create([
            'name' => 'Sucursal antigua',
            'password' => bcrypt('password'),
            'status' => 'Cliente',
        ]);

        // Orden antigua: folios capturados como texto, sin documentos por folio.
        return Sale::unguarded(fn () => Sale::create([
            'id' => 4002,
            'branch_id' => $branch->id,
            'user_id' => $seller->id,
            'status' => 'Autorizada',
            'type' => 'venta',
            'total_amount' => 100,
            'billing_status' => 'Pre-facturada',
            'pre_invoice_folio' => $preInvoiceFolio,
            'stamped_invoice_folio' => $stampedInvoiceFolio,
        ]));
    }

    public function test_searching_by_folio_finds_orders_from_other_months(): void
    {
        [$sale] = $this->makeDashboardSale();

        // La orden pertenece al mes anterior al seleccionado por defecto.
        $sale->forceFill(['created_at' => now()->subMonthNoOverflow()])->save();

        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->get(route('billing.dashboard', ['search' => 'OV-' . $sale->id]))
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('salesForBilling.data', 1)
                ->where('salesForBilling.data.0.id', $sale->id));

        // Sin búsqueda por folio, el mes sigue filtrando la tabla.
        $this->actingAs($billing)
            ->get(route('billing.dashboard'))
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->has('salesForBilling.data', 0));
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
                'reason_code' => 'FP',
                'notes' => 'El cliente cambió de PPD a PUE.',
                'evidence' => UploadedFile::fake()->createWithContent('evidencia.png', base64_decode(self::PNG)),
            ])
            ->assertSessionHasNoErrors();

        $cancellation = InvoiceCancellationRequest::firstOrFail();

        $this->assertSame('F-OLD', $cancellation->folio);
        // El folio sustituto se captura después, en el modal de facturación.
        $this->assertNull($cancellation->replacement_folio);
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

    public function test_seller_can_edit_a_pending_cancellation_request_without_uploading_new_evidence(): void
    {
        [$sale, , $seller] = $this->makeSaleWithPreInvoice();
        $invoice = $sale->invoiceDocuments()->create([
            'type' => SaleInvoiceDocument::TYPE_INVOICE,
            'folio' => 'F-OLD',
        ]);
        $this->makeBillingUser();

        $this->actingAs($seller)
            ->post(route('sales.invoice-cancellation-requests.store', $sale), [
                'document_id' => $invoice->id,
                'cte' => 'CTE-123',
                'reason_code' => 'FP',
                'notes' => 'Motivo con un error de captura.',
                'evidence' => UploadedFile::fake()->createWithContent('evidencia.png', base64_decode(self::PNG)),
            ])
            ->assertSessionHasNoErrors();

        $cancellation = InvoiceCancellationRequest::firstOrFail();
        $this->assertCount(1, $cancellation->getMedia('request_evidence'));

        // Corregir la solicitud no obliga a volver a adjuntar la evidencia.
        $this->actingAs($seller)
            ->put(route('sales.invoice-cancellation-requests.update', [$sale, $cancellation]), [
                'cte' => 'CTE-CORREGIDO',
                'reason_code' => 'CU',
                'notes' => 'Motivo corregido.',
            ])
            ->assertSessionHasNoErrors();

        $cancellation->refresh();
        $this->assertSame('CTE-CORREGIDO', $cancellation->cte);
        $this->assertSame('CU', $cancellation->reason_code);
        $this->assertSame('Motivo corregido.', $cancellation->notes);
        $this->assertSame(InvoiceCancellationRequest::STATUS_PENDING, $cancellation->status);
        $this->assertCount(1, $cancellation->getMedia('request_evidence'));
    }

    public function test_a_completed_cancellation_request_cannot_be_edited(): void
    {
        [$sale, , $seller] = $this->makeSaleWithPreInvoice();
        $invoice = $sale->invoiceDocuments()->create([
            'type' => SaleInvoiceDocument::TYPE_INVOICE,
            'folio' => 'F-OLD',
        ]);

        $this->actingAs($seller)
            ->post(route('sales.invoice-cancellation-requests.store', $sale), [
                'document_id' => $invoice->id,
                'cte' => 'CTE-123',
                'reason_code' => 'FP',
                'evidence' => UploadedFile::fake()->createWithContent('evidencia.png', base64_decode(self::PNG)),
            ])
            ->assertSessionHasNoErrors();

        $cancellation = InvoiceCancellationRequest::firstOrFail();
        $cancellation->update(['status' => InvoiceCancellationRequest::STATUS_COMPLETED]);

        $this->actingAs($seller)
            ->put(route('sales.invoice-cancellation-requests.update', [$sale, $cancellation]), [
                'cte' => 'CTE-CORREGIDO',
                'reason_code' => 'CU',
            ])
            ->assertSessionHasErrors('cancellation_request');

        $this->assertSame('CTE-123', $cancellation->fresh()->cte);
    }

    public function test_seller_can_remove_attached_evidence_when_editing_a_cancellation_request(): void
    {
        [$sale, , $seller] = $this->makeSaleWithPreInvoice();
        $invoice = $sale->invoiceDocuments()->create([
            'type' => SaleInvoiceDocument::TYPE_INVOICE,
            'folio' => 'F-OLD',
        ]);

        $this->actingAs($seller)
            ->post(route('sales.invoice-cancellation-requests.store', $sale), [
                'document_id' => $invoice->id,
                'cte' => 'CTE-123',
                'reason_code' => 'FP',
                'evidence' => UploadedFile::fake()->createWithContent('evidencia-1.png', base64_decode(self::PNG)),
            ])
            ->assertSessionHasNoErrors();

        $cancellation = InvoiceCancellationRequest::firstOrFail();
        $cancellation->addMedia(UploadedFile::fake()->createWithContent('evidencia-2.png', base64_decode(self::PNG)))
            ->toMediaCollection('request_evidence');

        $this->assertCount(2, $cancellation->getMedia('request_evidence'));
        $removedId = $cancellation->getMedia('request_evidence')->first()->id;

        // La edición real viaja como POST con _method=PUT para que PHP parsee el multipart.
        $this->actingAs($seller)
            ->post(route('sales.invoice-cancellation-requests.update', [$sale, $cancellation]), [
                '_method' => 'PUT',
                'cte' => 'CTE-CORREGIDO',
                'reason_code' => 'CU',
                'remove_evidence' => [$removedId],
            ])
            ->assertSessionHasNoErrors();

        $evidence = $cancellation->fresh()->getMedia('request_evidence');
        $this->assertCount(1, $evidence);
        $this->assertNotSame((int) $removedId, (int) $evidence->first()->id);
        $this->assertSame('CTE-CORREGIDO', $cancellation->fresh()->cte);
    }

    public function test_removing_all_evidence_requires_uploading_a_new_image(): void
    {
        [$sale, , $seller] = $this->makeSaleWithPreInvoice();
        $invoice = $sale->invoiceDocuments()->create([
            'type' => SaleInvoiceDocument::TYPE_INVOICE,
            'folio' => 'F-OLD',
        ]);

        $this->actingAs($seller)
            ->post(route('sales.invoice-cancellation-requests.store', $sale), [
                'document_id' => $invoice->id,
                'cte' => 'CTE-123',
                'reason_code' => 'FP',
                'evidence' => UploadedFile::fake()->createWithContent('evidencia.png', base64_decode(self::PNG)),
            ])
            ->assertSessionHasNoErrors();

        $cancellation = InvoiceCancellationRequest::firstOrFail();
        $evidenceId = $cancellation->getMedia('request_evidence')->first()->id;

        $this->actingAs($seller)
            ->post(route('sales.invoice-cancellation-requests.update', [$sale, $cancellation]), [
                '_method' => 'PUT',
                'cte' => 'CTE-CORREGIDO',
                'reason_code' => 'CU',
                'remove_evidence' => [$evidenceId],
            ])
            ->assertSessionHasErrors('evidence');

        $this->assertCount(1, $cancellation->fresh()->getMedia('request_evidence'));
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

    public function test_completing_a_cancellation_registers_the_folio_entered_by_billing(): void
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
                'replacement_folio' => 'F-VENDEDOR',
                'reason_code' => 'RS',
                'evidence' => UploadedFile::fake()->createWithContent('evidencia.png', base64_decode(self::PNG)),
            ])
            ->assertSessionHasNoErrors();

        $cancellation = InvoiceCancellationRequest::firstOrFail();
        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->post(route('billing.invoice-cancellation-requests.complete', [$sale, $cancellation]), [
                'replacement_folio' => 'F-REAL',
                'replacement_pdf' => [UploadedFile::fake()->create('factura.pdf', 50, 'application/pdf')],
            ])
            ->assertSessionHasNoErrors();

        // El folio timbrado es el que captura facturación, no el del formulario del vendedor.
        $this->assertSame('F-REAL', $sale->fresh()->stamped_invoice_folio);
        $this->assertNull($sale->invoiceDocuments()->where('folio', 'F-VENDEDOR')->first());
        $this->assertSame('F-REAL', $cancellation->fresh()->replacement_folio);

        $replacement = $sale->invoiceDocuments()->where('folio', 'F-REAL')->firstOrFail();
        $this->assertSame($preInvoice->id, $replacement->pre_invoice_document_id);
    }

    public function test_billing_requests_table_hides_pre_invoices_that_already_have_a_stamped_invoice(): void
    {
        [$sale, $document] = $this->makeDashboardSale();

        $document->update([
            'status' => SaleInvoiceDocument::STATUS_STAMPING_REQUESTED,
            'stamping_requested_at' => now(),
        ]);

        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->get(route('billing.dashboard'))
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->has('billingRequests', 1));

        // Al registrar el folio timbrado desde la columna de la pre-factura, la
        // solicitud deja de aparecer en la tabla de pendientes.
        $sale->addInvoiceDocument('F-200', $document->refresh());

        $this->actingAs($billing)
            ->get(route('billing.dashboard'))
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->has('billingRequests', 0));
    }

    public function test_registering_an_existing_independent_folio_links_it_to_the_pre_invoice(): void
    {
        [$sale, $document] = $this->makeSaleWithPreInvoice();
        $document->update(['status' => SaleInvoiceDocument::STATUS_ACCEPTED]);
        $billing = $this->makeBillingUser();

        // Se registra primero desde el selector: queda sin pre-factura.
        $this->actingAs($billing)
            ->put(route('billing.update-folios', $sale), [
                'pre_invoice_folio' => 'PF-100',
                'stamped_invoice_folio' => 'F-500',
            ])
            ->assertSessionHasNoErrors();

        $invoice = $sale->fresh()->invoiceDocuments()->where('folio', 'F-500')->firstOrFail();
        $this->assertNull($invoice->pre_invoice_document_id);
        $this->assertTrue($invoice->is_independent);

        // Al capturarlo desde la columna de su pre-factura se vincula, sin duplicar.
        $this->actingAs($billing)
            ->post(route('billing.invoice-documents.store', $sale), [
                'folio' => 'F-500',
                'pre_invoice_document_id' => $document->id,
            ])
            ->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame($document->id, $invoice->pre_invoice_document_id);
        $this->assertFalse($invoice->is_independent);
        $this->assertSame(1, $sale->fresh()->invoiceDocuments()->where('folio', 'F-500')->count());
    }

    public function test_billing_requests_table_shows_changes_requested_even_with_a_linked_invoice(): void
    {
        [$sale, $document] = $this->makeDashboardSale();

        $document->update([
            'status' => SaleInvoiceDocument::STATUS_CHANGES_REQUESTED,
            'review_reason' => 'El cliente pidió corregir el RFC.',
        ]);

        // Aun con una factura registrada, la solicitud de cambios sigue pendiente.
        $sale->addInvoiceDocument('F-200', $document->refresh());

        $billing = $this->makeBillingUser();

        $this->actingAs($billing)
            ->get(route('billing.dashboard'))
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->has('billingRequests', 1));
    }

    private function makeDashboardSale(): array
    {
        $seller = User::factory()->create();
        $branch = Branch::create([
            'name' => 'Sucursal de prueba',
            'password' => bcrypt('password'),
            'status' => 'Cliente',
        ]);

        // El dashboard solo considera órdenes con id >= 4000.
        $sale = Sale::unguarded(fn () => Sale::create([
            'id' => 4001,
            'branch_id' => $branch->id,
            'user_id' => $seller->id,
            'status' => 'Autorizada',
            'type' => 'venta',
            'total_amount' => 100,
            'billing_status' => 'Pre-facturada',
            'pre_invoice_folio' => 'PF-100',
        ]));

        $sale->syncInvoiceDocuments();

        return [$sale, $sale->invoiceDocuments()->firstOrFail()];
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
