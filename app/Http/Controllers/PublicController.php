<?php

namespace App\Http\Controllers;

use App\Models\CourierProvider;
use App\Models\Shipment;
use App\Models\SystemSetting;
use App\Services\Courier\DelhiveryProvider;
use App\Services\Courier\PublicTrackingTimeline;
use App\Support\PolicyHtml;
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
            'final' => ($settings[$policy.'_status'] ?? 'draft') === 'final' && filled($settings[$policy] ?? null),
        ]);
    }

    public function sitemap()
    {
        $urls = [route('home'), route('register')];
        $keys = [];
        foreach (array_keys(self::POLICIES) as $slug) {
            $keys[] = $slug;
            $keys[] = $slug.'_status';
        }
        $settings = SystemSetting::whereIn('key', $keys)->pluck('value', 'key');
        foreach (array_keys(self::POLICIES) as $slug) {
            if (($settings[$slug.'_status'] ?? null) === 'final' && filled($settings[$slug] ?? null)) {
                $urls[] = route('public.policy', ['policy' => $slug]);
            }
        }

        return response()->view('public.sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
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
                $result = PublicTrackingTimeline::fromTracking($tracking);
            } catch (\Throwable) {
                $result = null;
                $error = 'Tracking is temporarily unavailable. Please try again later.';
            }
        }

        return response()->view('public.home', ['contacts' => $this->settings(), 'result' => $result, 'trackingError' => $error, 'awb' => $data['awb']])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }
}
