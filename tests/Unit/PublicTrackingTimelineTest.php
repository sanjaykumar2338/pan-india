<?php

namespace Tests\Unit;

use App\Services\Courier\PublicTrackingTimeline;
use PHPUnit\Framework\TestCase;

class PublicTrackingTimelineTest extends TestCase
{
    public function test_current_status_does_not_confirm_missing_intermediate_scans(): void
    {
        $result = PublicTrackingTimeline::fromTracking([
            'status' => 'In Transit',
            'raw' => ['Shipment' => [
                'Status' => ['StatusDateTime' => '2026-12-28T12:49:00', 'Instructions' => 'Private customer address'],
                'Scans' => [
                    ['ScanDetail' => ['Scan' => 'Manifest uploaded', 'ScanDateTime' => '2026-12-27T17:48:00', 'ScannedLocation' => 'Pune_Sudhwadi_GW (Maharashtra)', 'Instructions' => 'Private phone']],
                    ['ScanDetail' => ['Scan' => 'In Transit', 'ScanDateTime' => '2026-12-28T12:49:00', 'ScannedLocation' => 'House 12 Private Road']],
                ],
            ]],
        ]);

        $this->assertSame(['completed', 'unconfirmed', 'unconfirmed', 'current', 'upcoming', 'upcoming'], array_column($result['stages'], 'state'));
        $this->assertSame('No scan reported', $result['stages'][1]['note']);
        $this->assertNull($result['stages'][1]['time']);
        $this->assertSame('Pune, Maharashtra', $result['events'][0]['location']);
        $this->assertNull($result['events'][1]['location']);
        $this->assertSame('Manifested', $result['events'][0]['status']);
        $this->assertSame('28 Dec 2026, 12:49', $result['updated']);
        $this->assertStringNotContainsString('Private', json_encode($result));
    }

    public function test_explicit_ready_and_pickup_scans_are_marked_complete(): void
    {
        $scans = [];
        foreach (['Manifested', 'Ready to ship', 'Pickup scheduled', 'Shipment picked up', 'Out for Delivery', 'Delivered'] as $label) {
            $scans[] = ['ScanDetail' => ['Scan' => $label, 'ScanDateTime' => '2026-12-28T12:49:00']];
        }
        $result = PublicTrackingTimeline::fromTracking(['status' => 'Delivered', 'raw' => ['Scans' => $scans]]);

        $this->assertSame(['completed', 'completed', 'completed', 'unconfirmed', 'completed', 'current'], array_column($result['stages'], 'state'));
        $this->assertSame('Pickup scheduled', $result['events'][2]['status']);
        $this->assertSame('Picked up', $result['events'][3]['status']);
    }

    public function test_status_without_matching_scan_is_labeled_as_courier_status(): void
    {
        $result = PublicTrackingTimeline::fromTracking(['status' => 'Out for Delivery', 'raw' => [
            'Status' => ['StatusDateTime' => '2026-12-28T14:00:00'],
            'Scans' => [['ScanDetail' => ['Scan' => 'Not manifested']]],
        ]]);

        $this->assertSame('current', $result['stages'][4]['state']);
        $this->assertSame('unconfirmed', $result['stages'][0]['state']);
        $this->assertSame('Current courier status; no matching scan', $result['stages'][4]['note']);
        $this->assertSame('28 Dec 2026, 14:00', $result['stages'][4]['time']);
        $this->assertSame('Courier update', $result['events'][0]['status']);
    }
}
