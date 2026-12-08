<?php

namespace App\Policies;

use App\Models\AgentDocument;
use App\Models\User;

class AgentDocumentPolicy
{
    public function view(User $user, AgentDocument $document): bool
    {
        return $user->isAdmin() || $user->id === $document->user_id;
    }
}
