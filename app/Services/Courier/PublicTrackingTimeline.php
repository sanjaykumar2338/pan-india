<?php

namespace App\Services\Courier;

use Carbon\Carbon;

final class PublicTrackingTimeline
{
    private const STAGES = [
        'manifested' => 'Manifested',
        'ready' => 'Ready to ship',
        'pickup' => 'Pickup',
        'transit' => 'In transit',
        'out_for_delivery' => 'Out for delivery',
        'delivered' => 'Delivered',
    ];

    private const PUBLIC_STATUSES = [
        'Manifested', 'Ready to Ship', 'Pickup Scheduled', 'Picked Up', 'In Transit',
        'Pending', 'Dispatched', 'Out for Delivery', 'Delivered', 'RTO', 'Returned',
        'Cancelled', 'Not Picked',
    ];

    public static function fromTracking(array $tracking): array
    {
        $raw = $tracking['raw']['Shipment'] ?? $tracking['raw'] ?? [];
        $raw = is_array($raw) ? $raw : [];
        $status = self::publicStatus($tracking['status'] ?? null);
        $events = [];
        $observed = [];

        foreach (array_slice(is_array($raw['Scans'] ?? null) ? $raw['Scans'] : [], -50) as $scan) {
            $detail = is_array($scan) && is_array($scan['ScanDetail'] ?? null) ? $scan['ScanDetail'] : [];
            $scanName = is_string($detail['Scan'] ?? null) ? trim($detail['Scan']) : '';
            $stage = self::stageFor($scanName);
            $event = [
                'status' => self::scanLabel($scanName, $stage),
                'time' => self::date($detail['ScanDateTime'] ?? null),
                'location' => self::location($detail['ScannedLocation'] ?? null),
            ];
            $events[] = $event;
            if ($stage !== null) {
                $observed[$stage] = $event;
            }
        }

        $keys = array_keys(self::STAGES);
        $current = self::stageFor($status);
        $currentIndex = $current === null ? -1 : array_search($current, $keys, true);
        foreach (array_keys($observed) as $stage) {
            $currentIndex = max($currentIndex, array_search($stage, $keys, true));
        }

        $updated = self::date($raw['Status']['StatusDateTime'] ?? null);
        $stages = [];
        foreach ($keys as $index => $key) {
            $scan = $observed[$key] ?? null;
            $state = $index === $currentIndex ? 'current' : ($index > $currentIndex ? 'upcoming' : ($scan ? 'completed' : 'unconfirmed'));
            $stages[] = [
                'label' => self::STAGES[$key],
                'state' => $state,
                'time' => $scan['time'] ?? ($state === 'current' && $key === $current ? $updated : null),
                'note' => $scan ? 'Recorded scan' : ($state === 'current' && $key === $current ? 'Current courier status; no matching scan' : ($state === 'unconfirmed' ? 'No scan reported' : 'Awaiting update')),
            ];
        }

        return compact('status', 'updated', 'events', 'stages');
    }

    private static function stageFor(string $value): ?string
    {
        $value = strtolower(trim($value));
        return match (true) {
            in_array($value, ['out for delivery', 'shipment out for delivery'], true) => 'out_for_delivery',
            $value === 'delivered' => 'delivered',
            in_array($value, ['ready to ship', 'ready for pickup'], true) => 'ready',
            in_array($value, ['pickup scheduled', 'pick up scheduled', 'shipment picked up', 'picked up', 'pickup completed'], true) => 'pickup',
            in_array($value, ['in transit', 'dispatched'], true) => 'transit',
            in_array($value, ['manifested', 'manifest uploaded', 'order manifested', 'shipment manifested'], true) => 'manifested',
            default => null,
        };
    }

    private static function scanLabel(string $scan, ?string $stage): string
    {
        return match ($stage) {
            'manifested' => 'Manifested',
            'ready' => 'Ready to ship',
            'pickup' => str_contains(strtolower($scan), 'scheduled') ? 'Pickup scheduled' : 'Picked up',
            'transit' => 'In Transit',
            'out_for_delivery' => 'Out for Delivery',
            'delivered' => 'Delivered',
            default => 'Courier update',
        };
    }

    private static function publicStatus(mixed $status): string
    {
        return is_string($status) && in_array($status, self::PUBLIC_STATUSES, true) ? $status : 'Processing';
    }

    private static function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $value)) {
            return null;
        }
        try {
            return Carbon::parse($value)->format('d M Y, H:i');
        } catch (\Throwable) {
            return null;
        }
    }

    private static function location(mixed $value): ?string
    {
        if (! is_string($value) || strlen($value) > 100 || preg_match('/\d|@|\b(?:road|street|house|flat|apartment|floor|plot|near)\b/i', $value)) {
            return null;
        }
        // Show only a coarse city/state from a facility label, never a free-text address.
        if (preg_match('/^([A-Za-z][A-Za-z .-]{1,39})_[A-Za-z _-]*(?:_GW|_Hub|_DC) \(([A-Za-z ]+)\)$/i', $value, $parts)
            || preg_match('/^([A-Za-z][A-Za-z .-]{1,39})\s+(?:Hub|Gateway|GW|DC|Facility|Center)\s*\(([A-Za-z ]+)\)$/i', $value, $parts)) {
            return trim($parts[1]).', '.trim($parts[2]);
        }
        if (preg_match('/^([A-Za-z][A-Za-z .-]{1,39})\s+(?:Hub|Gateway|GW|DC|Facility|Center)$/i', $value, $parts)) {
            return trim($parts[1]);
        }
        return null;
    }
}
