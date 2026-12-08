<?php

namespace App\Providers;

use App\Models\AgentDocument;
use App\Models\Shipment;
use App\Policies\AgentDocumentPolicy;
use App\Policies\ShipmentPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Gate::policy(AgentDocument::class, AgentDocumentPolicy::class);
        Gate::policy(Shipment::class, ShipmentPolicy::class);
    }
}
