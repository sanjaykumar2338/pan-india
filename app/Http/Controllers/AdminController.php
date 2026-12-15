<?php

namespace App\Http\Controllers;

use App\Models\AgentDocument;
use App\Models\AuditLog;
use App\Models\CourierProvider;
use App\Models\InwardParcel;
use App\Models\ParcelHandover;
use App\Models\PaymentTransaction;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Courier\CourierManager;
use App\Services\Courier\PickupLocationService;
use App\Services\Reporting\DashboardActivity;
use App\Services\Wallet\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class AdminController extends Controller
{
    public function dashboard(DashboardActivity $activity)
    {
        $stats = ['total_agents' => User::where('role', 'agent')->count(), 'active_agents' => User::where('role', 'agent')->where('status', 'active')->count(),
            'pending_agents' => User::where('role', 'agent')->where('status', 'pending')->count(), 'total_parcels' => Shipment::count(), 'inward_parcels' => InwardParcel::count(), 'outward_handovers' => ParcelHandover::count(),
            'today_bookings' => Shipment::where('status', 'booked')->whereDate('created_at', today())->count(), 'wallet_collections_paise' => PaymentTransaction::where('status', 'completed')->sum('amount_paise'),
            'revenue_paise' => Shipment::where('status', 'booked')->sum('quoted_amount_paise'), 'commission_paise' => Shipment::where('status', 'booked')->sum('commission_paise')];

        return view('admin.dashboard', ['series' => $activity->series(), 'stats' => $stats, 'recent' => WalletTransaction::latest()->limit(5)->get(), 'providers' => CourierProvider::all(), 'wallet_total_paise' => Wallet::sum('balance_paise'), 'recentInward' => InwardParcel::with('user')->latest()->limit(5)->get(), 'recentHandovers' => ParcelHandover::with('user')->latest()->limit(5)->get()]);
    }

    public function agents(Request $request)
    {
        $query = User::with('profile')->where('role', 'agent');
        if ($request->query('status')) {
            $query->where('status', $request->query('status'));
        }

        return view('admin.agents', ['agents' => $query->latest()->paginate(20)]);
    }

    public function showAgent(User $agent)
    {
        abort_unless($agent->role === 'agent', 404);

        return view('admin.agent', ['agent' => $agent->load(['profile', 'documents', 'wallet'])]);
    }

    public function status(Request $request, User $agent)
    {
        abort_unless($agent->role === 'agent', 404);
        $data = $request->validate(['status' => 'required|in:active,rejected,suspended']);
        if ($agent->status === 'pending' && $data['status'] === 'suspended') {
            return back()->withErrors(['status' => 'Approve the agent before suspension.']);
        }
        DB::transaction(function () use ($agent, $data, $request) {
            $old = $agent->status;
            $agent->update($data);
            if ($data['status'] === 'active') {
                app(WalletService::class)->ensure($agent->fresh());
                $delhivery = CourierProvider::where('code', 'delhivery')->first();
                if ($delhivery) {
                    app(PickupLocationService::class)->ensure($agent->fresh(), $delhivery);
                }
            }
            AuditLog::create(['actor_id' => $request->user()->id, 'action' => 'agent.status_changed', 'subject_type' => User::class, 'subject_id' => $agent->id, 'metadata' => ['from' => $old, 'to' => $data['status']]]);
        });

        if ($data['status'] === 'active') {
            $provider = CourierProvider::where('code', 'delhivery')->first();
            if ($provider?->enabled && $provider->api_token && app(CourierManager::class)->provider('delhivery')->supportsLiveBooking()) {
                $location = app(PickupLocationService::class)->ensure($agent->fresh(), $provider);
                if (in_array($location->status, ['not_registered', 'failed'], true)) {
                    app(PickupLocationService::class)->register($location);
                }
            }
        }

        return back()->with('status', 'Agent status updated.');
    }

    public function document(AgentDocument $document)
    {
        abort_unless($document->user->role === 'agent', 404);
        Gate::authorize('view', $document);

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    public function shipments()
    {
        return view('shared.shipments', ['shipments' => Shipment::with('user')->latest()->paginate(20), 'admin' => true]);
    }

    private function filters(Request $request): array
    {
        return $request->validate(['agent_id' => 'nullable|integer|exists:users,id', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
    }

    private function walletQuery(array $filters)
    {
        $query = WalletTransaction::with('wallet.user.profile');
        if (! empty($filters['agent_id'])) {
            $query->whereHas('wallet', fn ($q) => $q->where('user_id', $filters['agent_id']));
        }
        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        return $query;
    }

    private function rechargeQuery(array $filters)
    {
        $query = PaymentTransaction::with('user')->where('method', 'razorpay');
        if (! empty($filters['agent_id'])) {
            $query->where('user_id', $filters['agent_id']);
        }
        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        return $query;
    }

    public function transactions(Request $request)
    {
        $filters = $this->filters($request);

        return view('shared.transactions', ['transactions' => $this->walletQuery($filters)->latest()->paginate(20)->withQueryString(), 'admin' => true,
            'wallets' => Wallet::with('user.profile')->paginate(20), 'agents' => User::with('profile')->where('role', 'agent')->orderBy('name')->get(), 'filters' => $filters]);
    }

    public function reports(Request $request)
    {
        $filters = $this->filters($request);
        $query = $this->rechargeQuery($filters);

        return view('admin.reports', ['payments' => (clone $query)->latest()->paginate(20)->withQueryString(),
            'completed_paise' => (clone $query)->where('status', 'completed')->sum('amount_paise'),
            'pending_count' => (clone $query)->whereIn('status', ['pending', 'failed'])->count(),
            'agents' => User::with('profile')->where('role', 'agent')->orderBy('name')->get(), 'filters' => $filters]);
    }

    public function rechargesCsv(Request $request)
    {
        $filters = $this->filters($request);

        return response()->streamDownload(function () use ($filters) {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, ['Reference', 'Agent ID', 'Agent', 'Shop', 'Email', 'Amount paise', 'Status', 'Order ID', 'Payment ID', 'Created']);
            foreach ($this->rechargeQuery($filters)->orderBy('id')->cursor() as $payment) {
                fputcsv($stream, [$payment->reference, $payment->user->id, $payment->user->name, $payment->user->profile?->shop_name, $payment->user->email, $payment->amount_paise, $payment->status, $payment->order_id, $payment->payment_id, $payment->created_at]);
            }
            fclose($stream);
        }, 'wallet-recharges.csv', ['Content-Type' => 'text/csv']);
    }
}
