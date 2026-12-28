<?php

namespace App\Http\Controllers;

use App\Models\CourierProvider;
use App\Models\Shipment;
use App\Models\SystemSetting;
use App\Services\Courier\DelhiveryProvider;
use App\Support\PolicyHtml;
use Carbon\Carbon;
use Illuminate\Http\Request;

class PublicController extends Controller
{
    public const POLICIES = ['privacy-policy' => 'Privacy Policy', 'terms-and-conditions' => 'Terms & Conditions', 'refund-cancellation-policy' => 'Refund & Cancellation Policy'];

    public static function draft(string $policy): string
    {
        return match ($policy) {
            'privacy-policy' => 'We use booking, contact and KYC information to provide courier services, review agent applications and support customers. Relevant information is shared with delivery and payment partners to fulfil these services. Public tracking does not display customer addresses or financial details. Contact support@zupomni.com for privacy requests. Retention periods and further privacy terms are pending client approval.',
            'terms-and-conditions' => 'Bookings are prepaid and subject to serviceability, courier acceptance and applicable restrictions. Agents must complete KYC and receive approval before booking. Customers must provide accurate shipment information and suitable packaging. Delivery estimates are not guarantees. Liability, prohibited goods and dispute terms are pending client approval.',
            default => 'Contact support@zupomni.com with your booking reference to request cancellation or review a payment issue. Cancellation eligibility depends on shipment processing and courier acceptance. Refund eligibility, deductions, processing timelines and wallet recharge terms are pending client approval. This draft does not promise an automatic refund.',
        };
    }

    private function settings(): array
    {
        return SystemSetting::publicContacts();
    }

    public function home()
    {
        return view('public.home', ['contacts' => $this->settings()]);
    }

    public function policy(string $policy)
    {
        $settings = SystemSetting::whereIn('key', [$policy, $policy.'_format', $policy.'_status'])->pluck('value', 'key');
        $content = $settings[$policy] ?? self::draft($policy);
        $html = ($settings[$policy.'_format'] ?? 'text') === 'html';

        return view('public.policy', [
            'contacts' => $this->settings(),
            'title' => self::POLICIES[$policy],
            'content' => $html ? PolicyHtml::sanitize($content) : $content,
            'html' => $html,
            'final' => ($settings[$policy.'_status'] ?? 'draft') === 'final',
        ]);
    }

    public function track(Request $request, DelhiveryProvider $courier)
    {
        $data = $request->validate(['awb' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{6,40}$/']]);
        $shipment = Shipment::where('tracking_number', $data['awb'])->first();
        $provider = $shipment ? CourierProvider::whereKey($shipment->courier_provider_id)->where('code', 'delhivery')->whereNotNull('api_token')->first() : null;
        $result = null;
        $error = 'Shipment not found. Check your ZUPOMNI tracking number.';
        $tracking = null;
        if ($provider) {
            try {
                $tracking = $courier->track($provider, $data['awb']);
                $error = null;
            } catch (\Throwable) {
                $error = 'Tracking is temporarily unavailable. Please try again later.';
            }
        } elseif (! $shipment && preg_match('/^[0-9]{10,20}$/D', $data['awb'])) {
            $production = CourierProvider::where('code', 'delhivery')->where('environment', 'production')
                ->whereNotNull('api_token')->first();
            if ($production && filled($production->api_token)) {
                try {
                    $lookup = $courier->trackPublic($production, $data['awb']);
                } catch (\Throwable) {
                    $lookup = ['outcome' => 'unavailable'];
                }
                if ($lookup['outcome'] === 'found') {
                    $tracking = $lookup['tracking'];
                    $error = null;
                } elseif ($lookup['outcome'] === 'rate_limited') {
                    $error = 'Tracking is busy. Please try again later.';
                } elseif ($lookup['outcome'] === 'unavailable') {
                    $error = 'Tracking is temporarily unavailable. Please try again later.';
                }
            } else {
                $error = 'Tracking is temporarily unavailable. Please try again later.';
            }
        }
        if ($tracking !== null) {
            try {
                $raw = $tracking['raw']['Shipment'] ?? $tracking['raw'];
                // Never expose free-text instructions, locations, addresses or provider payloads.
                $allowed = ['Manifested', 'In Transit', 'Pending', 'Dispatched', 'Out for Delivery', 'Delivered', 'RTO', 'Returned', 'Cancelled', 'Not Picked'];
                $safe = fn ($status) => in_array($status, $allowed, true) ? $status : 'Processing';
                $date = function ($value) {
                    if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $value)) {
                        return null;
                    }
                    try {
                        return Carbon::parse($value)->format('d M Y, H:i');
                    } catch (\Throwable) {
                        return null;
                    }
                };
                $events = [];
                foreach (array_slice(is_array($raw['Scans'] ?? null) ? $raw['Scans'] : [], -50) as $scan) {
                    $detail = is_array($scan) && is_array($scan['ScanDetail'] ?? null) ? $scan['ScanDetail'] : [];
                    $events[] = ['status' => $safe($detail['Scan'] ?? ''), 'time' => $date($detail['ScanDateTime'] ?? null)];
                }
                $result = ['status' => $safe($tracking['status']), 'updated' => $date($raw['Status']['StatusDateTime'] ?? null), 'events' => $events];
            } catch (\Throwable) {
                $result = null;
                $error = 'Tracking is temporarily unavailable. Please try again later.';
            }
        }

        return response()->view('public.home', ['contacts' => $this->settings(), 'result' => $result, 'trackingError' => $error, 'awb' => $data['awb']])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }
}
