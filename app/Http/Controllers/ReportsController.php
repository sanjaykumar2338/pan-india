<?php

namespace App\Http\Controllers;

use App\Models\InwardParcel;
use App\Models\ParcelHandover;
use App\Models\PaymentTransaction;
use App\Models\Shipment;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\WeightDispute;
use App\Services\Documents\PdfRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportsController extends Controller
{
    private function filters(Request $request, bool $admin): array
    {
        $data = $request->validate(['period' => 'nullable|in:daily,weekly,monthly,custom', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'agent_id' => 'nullable|integer|exists:users,id']);
        $period = $data['period'] ?? 'monthly';
        $today = CarbonImmutable::today();
        [$from, $to] = match ($period) {
            'daily' => [$today, $today], 'weekly' => [$today->startOfWeek(), $today->endOfWeek()],
            'monthly' => [$today->startOfMonth(), $today->endOfMonth()],
            default => [isset($data['from']) ? CarbonImmutable::parse($data['from']) : $today->startOfMonth(), isset($data['to']) ? CarbonImmutable::parse($data['to']) : $today],
        };
        return ['period' => $period, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'agent_id' => $admin ? ($data['agent_id'] ?? null) : $request->user()->id];
    }

    private function dated(Builder $query, array $filters, string $column = 'created_at'): Builder
    {
        return $query->whereDate($column, '>=', $filters['from'])->whereDate($column, '<=', $filters['to']);
    }

    private function data(array $filters): array
    {
        $agentId = $filters['agent_id'];
        $bookings = Shipment::with('user.profile')->where('status', 'booked')->when($agentId, fn ($q) => $q->where('user_id', $agentId))
            ->whereHas('events', fn ($q) => $q->where('status', 'booked')->whereDate('occurred_at', '>=', $filters['from'])->whereDate('occurred_at', '<=', $filters['to']));
        $recharges = $this->dated(PaymentTransaction::with('user.profile')->where('status', 'completed')->when($agentId, fn ($q) => $q->where('user_id', $agentId)), $filters, 'updated_at');
        $inward = $this->dated(InwardParcel::with('user.profile')->when($agentId, fn ($q) => $q->where('user_id', $agentId)), $filters, 'received_date');
        $outward = $this->dated(ParcelHandover::with('user.profile')->when($agentId, fn ($q) => $q->where('user_id', $agentId)), $filters, 'handed_at');
        $disputes = $this->dated(WeightDispute::with('shipment.user.profile')->where('status', 'settled')->whereHas('shipment', fn ($q) => $q->when($agentId, fn ($q) => $q->where('user_id', $agentId))), $filters);
        $weightCharges = (clone $disputes)->sum('amount_paise');
        $retail = (clone $bookings)->sum(DB::raw('COALESCE(retail_charge_paise, quoted_amount_paise)'));
        $cost = (clone $bookings)->sum('base_rate_paise');
        $commission = (clone $bookings)->sum('commission_paise');
        return ['filters' => $filters, 'bookings' => $bookings->latest()->get(), 'recharges' => $recharges->latest()->get(), 'inward' => $inward->latest()->get(), 'outward' => $outward->latest()->get(), 'disputes' => $disputes->latest()->get(),
            'summary' => ['bookings' => $bookings->count(), 'recharges' => $recharges->sum('amount_paise'), 'courier_cost' => $cost + $weightCharges, 'weight_charges' => $weightCharges, 'commission' => $commission,
                'booking_revenue' => $bookings->sum('quoted_amount_paise'), 'retail' => $retail, 'profit' => $retail - $bookings->sum('quoted_amount_paise') - $weightCharges,
                'inward' => $inward->count(), 'outward' => $outward->count()],
            'agents' => User::with('profile')->where('role', 'agent')->orderBy('name')->get()];
    }

    private function agentData(array $data): array
    {
        $data['summary'] = array_intersect_key($data['summary'], array_flip(['bookings', 'recharges', 'weight_charges', 'booking_revenue', 'retail', 'profit', 'inward', 'outward']));
        return $data;
    }

    public function admin(Request $request) { return view('reports.index', $this->data($this->filters($request, true)) + ['admin' => true]); }
    public function agent(Request $request) { return view('reports.index', $this->agentData($this->data($this->filters($request, false))) + ['admin' => false]); }

    public function export(Request $request, string $format, PdfRenderer $pdf)
    {
        abort_unless(in_array($format, ['csv', 'pdf'], true), 404);
        $admin = $request->user()->isAdmin();
        $data = $this->data($this->filters($request, $admin));
        if (! $admin) { $data = $this->agentData($data); }
        $data['admin'] = $admin;
        if ($format === 'pdf') {
            return $pdf->response($pdf->render('reports.pdf', $data), 'financial-report.pdf');
        }
        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Financial report', $data['filters']['from'], $data['filters']['to']]);
            foreach ($data['summary'] as $key => $value) { fputcsv($out, [$key, $value]); }
            foreach (['bookings' => $data['admin'] ? ['Reference','Agent ID','Agent','Shop','Courier cost paise','Admin commission paise','Courier Rate (Wallet Deduction) paise','Agent commission paise','Final Customer Price paise'] : ['Reference','Agent ID','Agent','Shop','Courier Rate (Wallet Deduction) paise','Agent commission paise','Final Customer Price paise'], 'recharges' => ['Reference','Agent ID','Agent','Shop','Amount paise'], 'disputes' => ['Case reference','Agent ID','Agent','Shop','Amount paise','Recovered paise'], 'inward' => ['AWB','Agent ID','Agent','Shop','Status'], 'outward' => ['AWB','Agent ID','Agent','Shop','Status']] as $section => $headings) {
                fputcsv($out, []); fputcsv($out, [strtoupper($section)]); fputcsv($out, $headings);
                foreach ($data[$section] as $row) {
                    fputcsv($out, match ($section) {
                        'bookings' => array_merge([$row->reference, $row->user->id, $row->user->name, $row->user->profile?->shop_name], $data['admin'] ? [$row->base_rate_paise, $row->commission_paise] : [], [$row->quoted_amount_paise, $row->agent_commission_paise ?? max(0, ($row->retail_charge_paise ?? $row->quoted_amount_paise) - $row->quoted_amount_paise), $row->retail_charge_paise ?? $row->quoted_amount_paise]),
                        'recharges' => [$row->reference, $row->user->id, $row->user->name, $row->user->profile?->shop_name, $row->amount_paise],
                        'disputes' => [$row->reference, $row->shipment->user->id, $row->shipment->user->name, $row->shipment->user->profile?->shop_name, $row->amount_paise, $row->recovered_paise],
                        default => [$row->awb, $row->user->id, $row->user->name, $row->user->profile?->shop_name, $row->status],
                    });
                }
            }
            fclose($out);
        }, 'financial-report.csv', ['Content-Type' => 'text/csv', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function statement(Request $request)
    {
        $filters = $this->filters($request, false);
        $wallet = $request->user()->wallet;
        return response()->streamDownload(function () use ($filters, $wallet) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date','Reference','Type','Amount paise','Balance paise','Security reserve paise','Shipment holds paise','Total protected paise','Available paise','Description']);
            if ($wallet) {
                $reservePaise = app(\App\Services\Wallet\WalletService::class)->reservePaise();
                foreach ($this->dated(WalletTransaction::where('wallet_id', $wallet->id), $filters)->orderBy('id')->cursor() as $t) {
                    $securityReserve = min((int) $t->balance_after_paise, $reservePaise);
                    $shipmentHolds = (int) ($t->hold_after_paise ?? 0);
                    fputcsv($out, [$t->created_at, $t->reference, $t->type, $t->amount_paise, $t->balance_after_paise, $securityReserve, $shipmentHolds, $securityReserve + $shipmentHolds, $t->available_after_paise, $t->description]);
                }
            }
            fclose($out);
        }, 'wallet-statement.csv', ['Content-Type' => 'text/csv', 'X-Content-Type-Options' => 'nosniff']);
    }
}
