<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Shipment extends Model
{
    protected $table = 'shipments';

    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function handover()
    {
        return $this->hasOne(ParcelHandover::class);
    }

    public function events()
    {
        return $this->hasMany(ShipmentEvent::class);
    }

    public function weightDisputes()
    {
        return $this->hasMany(WeightDispute::class);
    }
}
