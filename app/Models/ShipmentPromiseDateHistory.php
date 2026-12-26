<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentPromiseDateHistory extends Model
{
    protected $fillable = [
        'shipment_id',
        'previous_date',
        'new_date',
        'changed_by_user_id',
        'changed_by_name',
    ];

    protected $casts = [
        'previous_date' => 'date:Y-m-d',
        'new_date' => 'date:Y-m-d',
    ];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }
}
