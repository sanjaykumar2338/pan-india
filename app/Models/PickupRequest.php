<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PickupRequest extends Model
{
    protected $table = 'pickup_requests';

    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
