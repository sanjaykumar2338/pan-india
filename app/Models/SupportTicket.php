<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportTicket extends Model
{
    protected $guarded = [];

    public function user() { return $this->belongsTo(User::class); }
    public function repliedBy() { return $this->belongsTo(User::class, 'replied_by'); }
    public function messages() { return $this->hasMany(SupportTicketMessage::class)->oldest(); }
}
