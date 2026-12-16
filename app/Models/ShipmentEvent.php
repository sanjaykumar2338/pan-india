<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShipmentEvent extends Model
{
    protected $table = 'shipment_events';

    protected $guarded = [];

    protected $casts = [
        'occurred_at' => 'datetime',
    ];
}
