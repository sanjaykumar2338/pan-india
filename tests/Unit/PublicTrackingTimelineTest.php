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

        $this->assertSame(['completed', 'unconfirmed', 'current', 'upcoming'], array_column($result['stages'], 'state'));
        $this->assertSame('No confirmed scan', $result['stages'][1]['note']);
        $this->assertNull($result['stages'][1]['time']);
        $this->assertSame('Pune, Maharashtra', $result['events'][0]['location']);
        $this->assertNull($result['events'][1]['location']);
        $this->assertSame('Manifested', $result['events'][0]['status']);
        $this->assertSame('28 Dec 2026, 12:49', $result['updated']);
        $this->assertStringNotContainsString('Private', json_encode($result));
    }

    public function test_pickup_schedule_alone_does_not_confirm_handover(): void
    {
        $scans = [];
        foreach (['Manifested', 'Ready to ship', 'Pickup scheduled', 'Out for Delivery'] as $label) {
            $scans[] = ['ScanDetail' => ['Scan' => $label, 'ScanDateTime' => '2026-12-28T12:49:00']];
        }
        $result = PublicTrackingTimeline::fromTracking(['status' => 'Out for Delivery', 'raw' => ['Scans' => $scans]]);

        $this->assertSame(['completed', 'unconfirmed', 'current', 'upcoming'], array_column($result['stages'], 'state'));
        $this->assertSame('Pickup scheduled', $result['events'][2]['status']);
        $this->assertSame('Out for Delivery', $result['events'][3]['status']);
    }

    public function test_confirmed_pickup_date_route_and_eta_are_mapped_without_private_fields(): void
    {
        $result = PublicTrackingTimeline::fromTracking(['status' => 'In Transit', 'raw' => [
            'Origin' => 'Pune_Sudhwadi_GW (Maharashtra)', 'Destination' => 'Mumbai Hub', 'ExpectedDeliveryDate' => '2026-12-30',
            'PickUpDate' => '2026-12-28T12:49:00', 'Consignee' => 'Private Person', 'Charge' => 'SECRET',
            'Scans' => [['ScanDetail' => ['Scan' => 'Manifested']]],
        ]]);

        $this->assertSame('Pune, Maharashtra → Mumbai', $result['route']);
        $this->assertSame('30 Dec 2026', $result['eta']);
        $this->assertSame('completed', $result['stages'][1]['state']);
        $this->assertSame('Courier pickup date', $result['stages'][1]['note']);
        $this->assertSame('28 Dec 2026, 12:49', $result['stages'][1]['time']);
        $this->assertStringNotContainsString('Private', json_encode($result));
        $this->assertStringNotContainsString('SECRET', json_encode($result));
    }

    public function test_status_without_matching_scan_is_labeled_as_courier_status(): void
    {
        $result = PublicTrackingTimeline::fromTracking(['status' => 'Out for Delivery', 'raw' => [
            'Status' => ['StatusDateTime' => '2026-12-28T14:00:00'],
            'Scans' => [['ScanDetail' => ['Scan' => 'Not manifested']]],
        ]]);

        $this->assertSame('current', $result['stages'][2]['state']);
        $this->assertSame('unconfirmed', $result['stages'][0]['state']);
        $this->assertSame('Current courier status; no matching scan', $result['stages'][2]['note']);
        $this->assertSame('28 Dec 2026, 14:00', $result['stages'][2]['time']);
        $this->assertSame('Courier update', $result['events'][0]['status']);
    }

    public function test_latest_scan_location_uses_timestamp_even_when_scans_are_out_of_order(): void
    {
        $result = PublicTrackingTimeline::fromTracking(['status' => 'In Transit', 'raw' => [
            'Origin' => 'Delhi Hub',
            'Scans' => [
                ['ScanDetail' => ['Scan' => 'In Transit', 'ScanDateTime' => '2026-12-29T15:00:00', 'ScannedLocation' => 'Mumbai_Mankoli_C (Maharashtra)']],
                ['ScanDetail' => ['Scan' => 'Manifested', 'ScanDateTime' => '2026-12-27T09:00:00', 'ScannedLocation' => 'Pune Hub']],
                ['ScanDetail' => ['Scan' => 'Picked Up', 'ScanDateTime' => '2026-12-28T10:00:00', 'ScannedLocation' => 'Surat Hub']],
            ],
        ]]);

        $this->assertSame('Mumbai, Maharashtra', $result['location']);
        $this->assertSame(['Pune', 'Surat', 'Mumbai, Maharashtra'], array_column($result['events'], 'location'));
        $this->assertSame('29 Dec 2026, 15:00', $result['stages'][2]['time']);
    }

    public function test_missing_latest_scan_location_is_not_filled_from_earlier_scan_or_origin(): void
    {
        $result = PublicTrackingTimeline::fromTracking(['status' => 'In Transit', 'raw' => [
            'Origin' => 'Delhi Hub',
            'Destination' => 'Mumbai Hub',
            'Scans' => [
                ['ScanDetail' => ['Scan' => 'In Transit', 'ScanDateTime' => '2026-12-29T15:00:00']],
                ['ScanDetail' => ['Scan' => 'Manifested', 'ScanDateTime' => '2026-12-27T09:00:00', 'ScannedLocation' => 'Pune Hub']],
            ],
        ]]);

        $this->assertNull($result['location']);
        $this->assertSame(['Pune', null], array_column($result['events'], 'location'));
        $this->assertSame('Delhi → Mumbai', $result['route']);
    }
}
