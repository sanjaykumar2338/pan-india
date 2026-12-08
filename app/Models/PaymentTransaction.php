<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentTransaction extends Model
{
    protected $table = 'payment_transactions';

    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
