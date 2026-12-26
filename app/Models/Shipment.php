<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

class Shipment extends Model implements HasMedia, Auditable
{
    use InteractsWithMedia, AuditableTrait;

    protected $fillable = [
        'id',
        'sale_id',
        'status', // Pendiente, Enviado
        'promise_date',
        'shipping_company',
        'tracking_guide',
        'number_of_packages',
        'shipping_cost',
        'notes',
        'sent_by',
        'sent_at',
        'original_promise_date',
        'entered_shipping_at',
        'oc_wait_started_at',
        'oc_wait_ended_at',
        'oc_wait_reason',
        'oc_wait_started_by',
        'oc_wait_ended_by',
        'sent_registered_by',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'sent_at' => 'datetime',
        'entered_shipping_at' => 'datetime',
        'oc_wait_started_at' => 'datetime',
        'oc_wait_ended_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Shipment $shipment) {
            if ($shipment->promise_date && !$shipment->original_promise_date) {
                $shipment->original_promise_date = $shipment->promise_date;
            }
        });

        static::updating(function (Shipment $shipment) {
            if (!$shipment->isDirty('promise_date')) {
                return;
            }

            $previous = $shipment->getOriginal('promise_date');
            $previousDate = $previous ? Carbon::parse($previous)->toDateString() : null;
            $newDate = $shipment->promise_date ? Carbon::parse($shipment->promise_date)->toDateString() : null;

            if ($previousDate === $newDate) {
                return;
            }

            if (!$shipment->original_promise_date && $previousDate) {
                $shipment->original_promise_date = $previousDate;
            }

            ShipmentPromiseDateHistory::create([
                'shipment_id' => $shipment->id,
                'previous_date' => $previousDate,
                'new_date' => $newDate,
                'changed_by_user_id' => auth()->id(),
                'changed_by_name' => auth()->user()?->name,
            ]);
        });
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('shipment-evidence');
        $this->addMediaCollection('shipment-received-evidence');
        $this->addMediaCollection('shipment-oc-wait-evidence');
    }

    // --- RELACIONES ---

    /** Un envío pertenece a una venta */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** Un envío contiene muchos productos */
    public function shipmentProducts(): HasMany
    {
        return $this->hasMany(ShipmentProduct::class);
    }

    public function promiseDateHistories(): HasMany
    {
        return $this->hasMany(ShipmentPromiseDateHistory::class)->orderBy('created_at');
    }

    public function shippingEvents(): HasMany
    {
        return $this->hasMany(ShipmentShippingEvent::class)->orderBy('event_at');
    }

    public function isWaitingOc(): bool
    {
        return $this->oc_wait_started_at !== null
            && $this->oc_wait_ended_at === null
            && $this->status !== 'Enviado';
    }
}
