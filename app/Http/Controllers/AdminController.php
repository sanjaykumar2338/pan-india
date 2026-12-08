<?php

namespace App\Http\Controllers;

use App\Models\AgentDocument;
use App\Models\AuditLog;
use App\Models\CourierProvider;
use App\Models\PaymentTransaction;
use App\Models\Shipment;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class AdminController extends Controller
{
    public function dashboard()
    {
        $stats = ['total_agents' => User::where('role', 'agent')->count(), 'active_agents' => User::where('role', 'agent')->where('status', 'active')->count(),
            'pending_agents' => User::where('role', 'agent')->where('status', 'pending')->count(), 'total_parcels' => Shipment::count(),
            'today_bookings' => Shipment::whereDate('created_at', today())->count(), 'wallet_collections_paise' => WalletTransaction::where('amount_paise', '>', 0)->sum('amount_paise'),
            'revenue_paise' => PaymentTransaction::where('status', 'completed')->sum('amount_paise'), 'commission_paise' => Shipment::sum('commission_paise')];

        return view('admin.dashboard', ['stats' => $stats, 'recent' => WalletTransaction::latest()->limit(5)->get(), 'providers' => CourierProvider::all()]);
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
            AuditLog::create(['actor_id' => $request->user()->id, 'action' => 'agent.status_changed', 'subject_type' => User::class, 'subject_id' => $agent->id, 'metadata' => ['from' => $old, 'to' => $data['status']]]);
        });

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

    public function transactions()
    {
        return view('shared.transactions', ['transactions' => WalletTransaction::latest()->paginate(20), 'admin' => true]);
    }

    public function reports()
    {
        return view('admin.reports');
    }
}
