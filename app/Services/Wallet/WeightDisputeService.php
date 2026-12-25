<?php

namespace App\Services\Wallet;

use App\Models\AuditLog;
use App\Models\Shipment;
use App\Models\WeightDispute;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WeightDisputeService
{
    public function __construct(private WalletService $wallets) {}

    public function record(Shipment $shipment, string $reference, int $amountPaise, string $reason, int $actorId, int $revisedWeightGrams): WeightDispute
    {
        return DB::transaction(function () use ($shipment, $reference, $amountPaise, $reason, $actorId, $revisedWeightGrams) {
            $shipment = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            if ($shipment->status !== 'booked' || ! $shipment->tracking_number) {
                throw ValidationException::withMessages(['shipment' => 'A confirmed booking with an AWB is required.']);
            }
            if (WeightDispute::where('shipment_id', $shipment->id)->where('reference', $reference)->exists()
                || WeightDispute::where('shipment_id', $shipment->id)->whereIn('status', ['pending', 'disputed'])->exists()) {
                throw ValidationException::withMessages(['reference' => 'An active or duplicate weight adjustment already exists.']);
            }
            if ($revisedWeightGrams <= 0 || $amountPaise <= 0) {
                throw ValidationException::withMessages(['weight' => 'Revised weight and charge must be positive.']);
            }
            $wallet = $this->wallets->ensure($shipment->user);
            $dispute = WeightDispute::create(['shipment_id' => $shipment->id, 'reference' => $reference, 'amount_paise' => $amountPaise, 'revised_weight_grams' => $revisedWeightGrams, 'reason' => $reason, 'status' => 'pending', 'recorded_by' => $actorId]);
            // WalletService serializes the wallet row and enforces the protected reserve.
            $this->wallets->apply($wallet, 'hold', $amountPaise, 'weight-dispute:'.$dispute->id.':hold', 'Weight adjustment pending '.$reference);
            $this->audit($dispute, $actorId, 'recorded');

            return $dispute;
        }, 3);
    }

    public function agentAction(WeightDispute $dispute, int $agentId, string $action, ?string $comment = null, ?string $proofPath = null): WeightDispute
    {
        return DB::transaction(function () use ($dispute, $agentId, $action, $comment, $proofPath) {
            $dispute = WeightDispute::whereKey($dispute->id)->lockForUpdate()->firstOrFail();
            abort_unless($dispute->shipment->user_id === $agentId, 403);
            if ($dispute->status !== 'pending') {
                throw ValidationException::withMessages(['dispute' => 'This adjustment has already been answered.']);
            }
            if ($action === 'accept') {
                $this->settle($dispute);
                $dispute->update(['status' => 'settled', 'recovered_paise' => $dispute->amount_paise, 'resolved_at' => now()]);
            } elseif ($action === 'dispute' && $comment && $proofPath) {
                $dispute->update(['status' => 'disputed', 'agent_comment' => $comment, 'proof_path' => $proofPath]);
            } else {
                throw ValidationException::withMessages(['dispute' => 'A comment and proof image are required for a dispute.']);
            }
            $this->audit($dispute, $agentId, $action);

            return $dispute->fresh();
        }, 3);
    }

    public function review(WeightDispute $dispute, int $adminId, string $decision, string $reason): WeightDispute
    {
        return DB::transaction(function () use ($dispute, $adminId, $decision, $reason) {
            $dispute = WeightDispute::whereKey($dispute->id)->lockForUpdate()->firstOrFail();
            if ($dispute->status !== 'disputed') {
                throw ValidationException::withMessages(['dispute' => 'Only a submitted dispute can be reviewed.']);
            }
            $wallet = $this->wallets->ensure($dispute->shipment->user);
            if ($decision === 'approve') {
                $this->wallets->apply($wallet, 'release', $dispute->amount_paise, 'weight-dispute:'.$dispute->id.':release', 'Weight dispute approved');
                $status = 'approved';
            } elseif ($decision === 'reject') {
                $this->settle($dispute);
                $status = 'settled';
            } else {
                throw ValidationException::withMessages(['decision' => 'Invalid decision.']);
            }
            $dispute->update(['status' => $status, 'recovered_paise' => $status === 'settled' ? $dispute->amount_paise : 0, 'review_reason' => $reason, 'reviewed_by' => $adminId, 'resolved_at' => now()]);
            $this->audit($dispute, $adminId, $decision);

            return $dispute->fresh();
        }, 3);
    }

    private function settle(WeightDispute $dispute): void
    {
        $wallet = $this->wallets->ensure($dispute->shipment->user);
        $this->wallets->apply($wallet, 'release', $dispute->amount_paise, 'weight-dispute:'.$dispute->id.':release', 'Weight adjustment hold released for settlement');
        $this->wallets->apply($wallet, 'debit', $dispute->amount_paise, 'weight-dispute:'.$dispute->id.':debit', 'Weight adjustment '.$dispute->reference);
    }

    private function audit(WeightDispute $dispute, int $actorId, string $action): void
    {
        AuditLog::create(['actor_id' => $actorId, 'action' => 'weight_dispute.'.$action, 'subject_type' => WeightDispute::class, 'subject_id' => $dispute->id,
            'metadata' => ['shipment_id' => $dispute->shipment_id, 'reference' => $dispute->reference, 'status' => $dispute->status, 'amount_paise' => $dispute->amount_paise,
                'revised_weight_grams' => $dispute->revised_weight_grams, 'reason' => $dispute->reason, 'agent_comment' => $dispute->agent_comment, 'review_reason' => $dispute->review_reason]]);
    }
}
