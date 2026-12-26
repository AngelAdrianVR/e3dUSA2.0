<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentShippingEvent extends Model
{
    protected $fillable = [
        'shipment_id',
        'type',
        'event_at',
        'user_id',
        'user_name',
        'description',
        'metadata',
    ];

    protected $casts = [
        'event_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }
}
