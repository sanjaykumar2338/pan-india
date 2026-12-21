<?php

namespace App\Console\Commands;

use App\Jobs\RegisterDelhiveryWarehouse;
use App\Models\CourierPickupLocation;
use App\Models\User;
use App\Services\Courier\PickupLocationService;
use Illuminate\Console\Command;

class SyncPickupLocations extends Command
{
    protected $signature = 'courier:sync-pickups {--queue : Queue unregistered approved agents after local repair}';
    protected $description = 'Repair local agent pickups, preserve existing warehouses, and optionally queue approved shops';

    public function handle(PickupLocationService $locations): int
    {
        $provider = $locations->delhivery();
        $count = 0;
        User::where('role', 'agent')->with('profile')->chunkById(100, function ($agents) use ($locations, $provider, &$count) {
            foreach ($agents as $agent) {
                $location = $locations->ensure($agent, $provider);
                if ($this->option('queue') && $agent->isActiveAgent() && $location->status === 'not_registered') {
                    $locations->queue($location);
                }
                $count++;
            }
        });
        // Never repeat an HTTP request whose worker may have died after sending it.
        CourierPickupLocation::where('courier_provider_id', $provider->id)->where('status', 'registering')->where('updated_at', '<', now()->subMinutes(15))
            ->update(['status' => 'needs_reconciliation', 'last_error' => 'Worker interrupted. Verify warehouse in Delhivery One before retrying.']);
        if ($this->option('queue')) {
            CourierPickupLocation::where('courier_provider_id', $provider->id)->where('status', 'queued')->where('updated_at', '<', now()->subMinutes(15))->each(function ($location) {
                RegisterDelhiveryWarehouse::dispatch($location->id)->onConnection('database');
                $location->touch();
            });
        }
        $this->info("Checked {$count} agents. Existing registered and business locations preserved.");

        return self::SUCCESS;
    }
}
