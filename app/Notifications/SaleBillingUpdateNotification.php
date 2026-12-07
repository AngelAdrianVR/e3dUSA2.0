<?php

namespace App\Notifications;

use App\Support\NotificationActor;
use App\Models\Sale;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Notifica al vendedor que creó la orden cuando facturación sube o actualiza
 * archivos de pre-factura o de factura timbrada.
 */
class SaleBillingUpdateNotification extends Notification
{
    use Queueable;

    protected Sale $sale;
    protected string $messageContent;

    public function __construct(Sale $sale, string $messageContent)
    {
        $this->sale = $sale;
        $this->messageContent = $messageContent;
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Actualización de Facturación',
            // Folio: OM- para las órdenes de muestra/regalo.
            'folio' => ($this->sale->type === 'muestra' ? 'OM-' : 'OV-') . $this->sale->id,
            'type' => 'facturacion',
            'url' => route('sales.show', $this->sale->id) . '?tab=fiscal',
            'message' => $this->messageContent,
            'icon' => 'fa-solid fa-file-invoice-dollar text-emerald-500',
            'actor' => NotificationActor::from(auth()->user()),
        ];
    }
}
