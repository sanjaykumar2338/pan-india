<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class StaffActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isStaff()) {
            abort_unless($request->user()->status === 'active', 403, 'Your staff account is inactive.');
        }
        $response = $next($request);
        if ($request->user()?->isAdmin()) {
            $reference = collect($request->route()?->parameters() ?? [])->first(fn ($value) => is_object($value) && isset($value->id));
            AuditLog::create(['actor_id' => $request->user()->id, 'action' => 'staff.activity', 'subject_type' => $reference ? get_class($reference) : null, 'subject_id' => $reference?->id, 'ip_address' => $request->ip(), 'metadata' => ['method' => $request->method(), 'path' => $request->path(), 'route' => $request->route()?->getName()]]);
        }

        return $response;
    }
}
