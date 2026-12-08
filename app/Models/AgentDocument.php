<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AgentDocument extends Model
{
    protected $table = 'agent_documents';

    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
