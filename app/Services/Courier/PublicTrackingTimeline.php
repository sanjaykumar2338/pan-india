<?php

namespace App\Services\Courier;

use Carbon\Carbon;

final class PublicTrackingTimeline
{
    private const STAGES = [
        'booked' => 'Booked',
        'pickup' => 'Picked Up',
        'transit' => 'In Transit',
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
        $location = null;

        $scans = array_map(function ($scan) {
            $detail = is_array($scan) && is_array($scan['ScanDetail'] ?? null) ? $scan['ScanDetail'] : [];
            return ['detail' => $detail, 'timestamp' => self::scanTimestamp($detail['ScanDateTime'] ?? null)];
        }, is_array($raw['Scans'] ?? null) ? $raw['Scans'] : []);
        usort($scans, fn ($a, $b) => $a['timestamp'] <=> $b['timestamp']);

        foreach (array_slice($scans, -50) as $scan) {
            $detail = $scan['detail'];
            $scanName = is_string($detail['Scan'] ?? null) ? trim($detail['Scan']) : '';
            $stage = self::stageFor($scanName);
            $event = [
                'status' => self::scanLabel($scanName, $stage),
                'time' => self::date($detail['ScanDateTime'] ?? null),
                'location' => self::location($detail['ScannedLocation'] ?? null),
            ];
            $events[] = $event;
            if ($scan['timestamp'] !== null) {
                $location = $event['location'];
            }
            if ($stage !== null) {
                $observed[$stage] = $event;
            }
        }

        $pickupDate = in_array($status, ['In Transit', 'Dispatched', 'Out for Delivery', 'Delivered', 'RTO', 'Returned'], true)
            ? self::date($raw['PickUpDate'] ?? null) : null;
        $keys = array_keys(self::STAGES);
        $current = self::stageFor($status);
        $currentIndex = $current === null ? -1 : array_search($current, $keys, true);
        foreach (array_keys($observed) as $stage) {
            $currentIndex = max($currentIndex, array_search($stage, $keys, true));
        }
        if ($pickupDate !== null) {
            $currentIndex = max($currentIndex, array_search('pickup', $keys, true));
        }

        $updated = self::date($raw['Status']['StatusDateTime'] ?? null);
        $origin = self::city($raw['Origin'] ?? null);
        $destination = self::city($raw['Destination'] ?? null);
        $route = $origin && $destination ? $origin.' → '.$destination : null;
        $eta = self::etaDate($raw['ExpectedDeliveryDate'] ?? $raw['Expected Delivery Date'] ?? null);
        $stages = [];
        foreach ($keys as $index => $key) {
            $scan = $observed[$key] ?? null;
            $confirmed = $scan !== null || ($key === 'pickup' && $pickupDate !== null);
            $state = $index === $currentIndex ? 'current' : ($index > $currentIndex ? 'upcoming' : ($confirmed ? 'completed' : 'unconfirmed'));
            $stages[] = [
                'label' => self::STAGES[$key],
                'state' => $state,
                'time' => $scan['time'] ?? ($key === 'pickup' ? $pickupDate : null) ?? ($state === 'current' && $key === $current ? $updated : null),
                'note' => $scan ? 'Recorded scan' : ($key === 'pickup' && $pickupDate !== null ? 'Courier pickup date' : ($state === 'current' && $key === $current ? 'Current courier status; no matching scan' : ($state === 'unconfirmed' ? 'No confirmed scan' : 'Awaiting update'))),
            ];
        }

        return compact('status', 'updated', 'events', 'stages', 'route', 'eta', 'location');
    }

    private static function stageFor(string $value): ?string
    {
        $value = strtolower(trim($value));
        return match (true) {
            in_array($value, ['out for delivery', 'shipment out for delivery'], true) => 'transit',
            $value === 'delivered' => 'delivered',
            in_array($value, ['shipment picked up', 'picked up', 'pickup completed'], true) => 'pickup',
            in_array($value, ['in transit', 'dispatched'], true) => 'transit',
            in_array($value, ['manifested', 'manifest uploaded', 'order manifested', 'shipment manifested'], true) => 'booked',
            default => null,
        };
    }

    private static function scanLabel(string $scan, ?string $stage): string
    {
        return match ($stage) {
            'booked' => 'Manifested',
            'pickup' => 'Picked up',
            'transit' => in_array(strtolower(trim($scan)), ['out for delivery', 'shipment out for delivery'], true) ? 'Out for Delivery' : 'In Transit',
            'delivered' => 'Delivered',
            default => match (strtolower(trim($scan))) {
                'ready to ship' => 'Ready to ship',
                'pickup scheduled', 'pick up scheduled' => 'Pickup scheduled',
                default => 'Courier update',
            },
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

    private static function scanTimestamp(mixed $value): ?int
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $value)) {
            return null;
        }
        try {
            return Carbon::parse($value)->getTimestamp();
        } catch (\Throwable) {
            return null;
        }
    }

    private static function etaDate(mixed $value): ?string
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            try {
                return Carbon::createFromFormat('!Y-m-d', $value)->format('d M Y');
            } catch (\Throwable) {
                return null;
            }
        }
        return self::date($value);
    }

    private static function location(mixed $value): ?string
    {
        if (! is_string($value) || strlen($value) > 100 || preg_match('/\d|@|\b(?:road|street|house|flat|apartment|floor|plot|near)\b/i', $value)) {
            return null;
        }
        // Show only a coarse city/state from a facility label, never a free-text address.
        if (preg_match('/^([A-Za-z][A-Za-z .-]{1,39})_[A-Za-z _-]*(?:_GW|_Hub|_DC|_C) \(([A-Za-z ]+)\)$/i', $value, $parts)
            || preg_match('/^([A-Za-z][A-Za-z .-]{1,39})\s+(?:Hub|Gateway|GW|DC|Facility|Center)\s*\(([A-Za-z ]+)\)$/i', $value, $parts)) {
            return trim($parts[1]).', '.trim($parts[2]);
        }
        if (preg_match('/^([A-Za-z][A-Za-z .-]{1,39})\s+(?:Hub|Gateway|GW|DC|Facility|Center)$/i', $value, $parts)) {
            return trim($parts[1]);
        }
        return null;
    }

    private static function city(mixed $value): ?string
    {
        $facility = self::location($value);
        if ($facility !== null) {
            return $facility;
        }
        if (! is_string($value) || strlen($value) > 50 || preg_match('/\d|@|\b(?:road|street|house|flat|apartment|floor|plot|near)\b/i', $value)) {
            return null;
        }
        return preg_match('/^[A-Za-z][A-Za-z .-]{1,39}$/D', $value) ? trim($value) : null;
    }
}
