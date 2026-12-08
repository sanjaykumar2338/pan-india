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
        $bookings = Shipment::with('user')->where('status', 'booked')->when($agentId, fn ($q) => $q->where('user_id', $agentId))
            ->whereHas('events', fn ($q) => $q->where('status', 'booked')->whereDate('occurred_at', '>=', $filters['from'])->whereDate('occurred_at', '<=', $filters['to']));
        $recharges = $this->dated(PaymentTransaction::with('user')->where('status', 'completed')->when($agentId, fn ($q) => $q->where('user_id', $agentId)), $filters, 'updated_at');
        $inward = $this->dated(InwardParcel::with('user')->when($agentId, fn ($q) => $q->where('user_id', $agentId)), $filters, 'received_date');
        $outward = $this->dated(ParcelHandover::with('user')->when($agentId, fn ($q) => $q->where('user_id', $agentId)), $filters, 'handed_at');
        $disputes = $this->dated(WeightDispute::with('shipment.user')->whereHas('shipment', fn ($q) => $q->when($agentId, fn ($q) => $q->where('user_id', $agentId))), $filters);
        $weightCharges = (clone $disputes)->sum('amount_paise');
        $retail = (clone $bookings)->sum('retail_charge_paise');
        $cost = (clone $bookings)->sum('base_rate_paise');
        $commission = (clone $bookings)->sum('commission_paise');
        return ['filters' => $filters, 'bookings' => $bookings->latest()->get(), 'recharges' => $recharges->latest()->get(), 'inward' => $inward->latest()->get(), 'outward' => $outward->latest()->get(), 'disputes' => $disputes->latest()->get(),
            'summary' => ['bookings' => $bookings->count(), 'recharges' => $recharges->sum('amount_paise'), 'courier_cost' => $cost + $weightCharges, 'weight_charges' => $weightCharges, 'commission' => $commission,
                'booking_revenue' => $bookings->sum('quoted_amount_paise'), 'retail' => $retail, 'profit' => $retail - $bookings->sum('quoted_amount_paise') - $weightCharges,
                'inward' => $inward->count(), 'outward' => $outward->count()],
            'agents' => User::where('role', 'agent')->orderBy('name')->get()];
    }

    public function admin(Request $request) { return view('reports.index', $this->data($this->filters($request, true)) + ['admin' => true]); }
    public function agent(Request $request) { return view('reports.index', $this->data($this->filters($request, false)) + ['admin' => false]); }

    public function export(Request $request, string $format, PdfRenderer $pdf)
    {
        abort_unless(in_array($format, ['csv', 'pdf'], true), 404);
        $admin = $request->user()->isAdmin();
        $data = $this->data($this->filters($request, $admin)) + ['admin' => $admin];
        if ($format === 'pdf') {
            return $pdf->response($pdf->render('reports.pdf', $data), 'financial-report.pdf');
        }
        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Financial report', $data['filters']['from'], $data['filters']['to']]);
            foreach ($data['summary'] as $key => $value) { fputcsv($out, [$key, $value]); }
            foreach (['bookings' => ['Reference','Agent','Courier cost paise','Commission paise','Booking revenue paise','Retail paise'], 'recharges' => ['Reference','Agent','Amount paise'], 'disputes' => ['Case reference','Agent','Amount paise','Recovered paise'], 'inward' => ['AWB','Agent','Status'], 'outward' => ['AWB','Agent','Status']] as $section => $headings) {
                fputcsv($out, []); fputcsv($out, [strtoupper($section)]); fputcsv($out, $headings);
                foreach ($data[$section] as $row) {
                    fputcsv($out, match ($section) {
                        'bookings' => [$row->reference, $row->user->name, $row->base_rate_paise, $row->commission_paise, $row->quoted_amount_paise, $row->retail_charge_paise],
                        'recharges' => [$row->reference, $row->user->name, $row->amount_paise],
                        'disputes' => [$row->reference, $row->shipment->user->name, $row->amount_paise, $row->recovered_paise],
                        default => [$row->awb, $row->user->name, $row->status],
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
            fputcsv($out, ['Date','Reference','Type','Amount paise','Balance paise','Held paise','Description']);
            if ($wallet) {
                foreach ($this->dated(WalletTransaction::where('wallet_id', $wallet->id), $filters)->orderBy('id')->cursor() as $t) {
                    fputcsv($out, [$t->created_at, $t->reference, $t->type, $t->amount_paise, $t->balance_after_paise, $t->hold_after_paise, $t->description]);
                }
            }
            fclose($out);
        }, 'wallet-statement.csv', ['Content-Type' => 'text/csv', 'X-Content-Type-Options' => 'nosniff']);
    }
}
