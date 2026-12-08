<?php

namespace App\Notifications;

use App\Models\Sale;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

class LowStockSaleNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Sale $sale,
        public Collection $products,
        public bool $sendMail = true
    ) {
    }

    /**
     * Se envía por correo y se guarda en la campana de notificaciones. El correo
     * se desactiva para los usuarios que comparten dirección con otro destinatario.
     */
    public function via(object $notifiable): array
    {
        return $this->sendMail ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Aviso: Stock bajo detectado tras Orden de Venta #' . $this->sale->id)
            ->markdown('emails.low-stock-notification', [
                'sale' => $this->sale,
                'products' => $this->products,
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $folio = 'OV-' . $this->sale->id;

        return [
            'title' => 'Alerta de inventario',
            'folio' => $folio,
            'sale_folio' => $folio,
            'type' => 'stock',
            'url' => route('sales.show', $this->sale, false),
            'message' => "La orden {$folio} dejó {$this->products->count()} producto(s) en stock mínimo. Revisa la reposición.",
            'icon' => 'fa-solid fa-triangle-exclamation',
            'product_count' => $this->products->count(),
        ];
    }
}
