<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InwardParcel extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['received_date' => 'date'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
