<?php

namespace App\Services\Wallet;

use App\Models\AuditLog;
use App\Models\Shipment;
use App\Models\Wallet;
use App\Models\WeightDispute;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WeightDisputeService
{
    public function __construct(private WalletService $wallets) {}

    public function record(Shipment $shipment, string $reference, int $amountPaise, string $reason, int $actorId): WeightDispute
    {
        return DB::transaction(function () use ($shipment, $reference, $amountPaise, $reason, $actorId) {
            $shipment = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            if ($shipment->status !== 'booked') {
                throw ValidationException::withMessages(['shipment' => 'Only confirmed bookings can have a weight adjustment.']);
            }
            if (WeightDispute::where('shipment_id', $shipment->id)->where('reference', $reference)->exists()) {
                throw ValidationException::withMessages(['reference' => 'This weight adjustment is already recorded.']);
            }
            $dispute = WeightDispute::create(compact('reference', 'reason') + ['shipment_id' => $shipment->id, 'amount_paise' => $amountPaise, 'recorded_by' => $actorId]);
            $wallet = $this->wallets->ensure($shipment->user);
            $this->wallets->recoverWeightDisputes($wallet);
            AuditLog::create(['actor_id' => $actorId, 'action' => 'weight_dispute.recorded', 'subject_type' => WeightDispute::class, 'subject_id' => $dispute->id, 'metadata' => ['shipment_id' => $shipment->id, 'amount_paise' => $amountPaise, 'recovered_paise' => $dispute->fresh()->recovered_paise]]);

            return $dispute->fresh();
        }, 3);
    }
}
