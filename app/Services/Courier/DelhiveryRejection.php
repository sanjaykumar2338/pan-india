<?php

namespace App\Services\Courier;

/** Maps provider response text to fixed messages; never returns the response text itself. */
final class DelhiveryRejection
{
    public static function fromResponse(mixed $response, int $httpStatus): ?array
    {
        if ($httpStatus === 401 || $httpStatus === 403) {
            return self::reason('authentication', 'Delhivery rejected the account credentials or environment.', true);
        }
        if ($httpStatus === 0 || $httpStatus >= 500 || ! is_array($response)) {
            return null;
        }

        $package = is_array($response['packages'][0] ?? null) ? $response['packages'][0] : [];
        $packageStatus = is_string($package['status'] ?? null) ? strtolower(trim($package['status'])) : '';
        $rejected = $httpStatus >= 400 && $httpStatus < 500
            || ($response['success'] ?? null) === false
            || in_array($packageStatus, ['failed', 'failure', 'error'], true);
        if (! $rejected) {
            return null;
        }

        $fields = ['rmk', 'remarks', 'error', 'errors', 'message', 'detail'];
        $text = json_encode([
            array_intersect_key($response, array_flip($fields)),
            array_intersect_key($package, array_flip($fields)),
        ], JSON_INVALID_UTF8_SUBSTITUTE);
        $text = strtolower(substr($text ?: '', 0, 4000));

        return match (true) {
            (bool) preg_match('/duplicate|already exist|already created|already raised/i', $text)
                => self::reason('duplicate', 'Delhivery reports an existing order or pickup request. Verify it in Delhivery One before resolving.', false),
            (bool) preg_match('/clientwarehouse matching query does not exist|wrong.{0,3}inactive.center|invalid pickup.location|warehouse.{0,40}(?:does not exist|not found|inactive)|pickup.location.{0,40}(?:invalid|not found|does not exist)/i', $text)
                => self::reason('warehouse', 'Delhivery rejected the pickup warehouse. Verify its exact registered name and active status.', true),
            (bool) preg_match('/pickup.date.{0,60}(?:past|invalid|missing|required|rejected)|date cannot be in past/i', $text)
                => self::reason('pickup_date', 'Delhivery rejected the pickup date. Check the date and courier scheduling rules.', true),
            (bool) preg_match('/pickup.time.{0,60}(?:invalid|missing|required|rejected)|time.slot.{0,40}(?:invalid|unavailable)|outside working.hours/i', $text)
                => self::reason('pickup_time', 'Delhivery rejected the pickup time. Check the available courier time slot.', true),
            (bool) preg_match('/(?:package.count|expected.package.count).{0,60}(?:invalid|missing|required|rejected|less than|greater than)/i', $text)
                => self::reason('package_count', 'Delhivery rejected the expected package count.', true),
            (bool) preg_match('/(?:invalid|missing|required|rejected|unserviceable).{0,40}(?:pin.?code|postal|\bpin\b)|(?:pin.?code|postal|\bpin\b).{0,40}(?:invalid|missing|required|rejected|not serviceable)/i', $text)
                => self::reason('pincode', 'Delhivery rejected the destination pincode.', true),
            (bool) preg_match('/(?:invalid|missing|required|rejected)[^.!?]{0,40}(?:phone|mobile)|(?:phone|mobile)[^.!?]{0,40}(?:invalid|missing|required|rejected)/i', $text)
                => self::reason('phone', 'Delhivery rejected the consignee phone number.', true),
            (bool) preg_match('/(?:invalid|missing|required|rejected).{0,40}(?:address|\badd\b)|(?:address|\badd\b).{0,40}(?:invalid|missing|required|rejected)/i', $text)
                => self::reason('address', 'Delhivery rejected the consignee address.', true),
            (bool) preg_match('/(?:payment.mode.{0,40}(?:invalid|missing|required|rejected)|(?:invalid|missing|required|rejected).{0,40}payment.mode)/i', $text)
                => self::reason('payment_mode', 'Delhivery rejected the payment mode.', true),
            (bool) preg_match('/format.key|format.*missing/i', $text)
                => self::reason('format', 'Delhivery rejected the shipment request format.', true),
            default => null,
        };
    }

    private static function reason(string $code, string $message, bool $definite): array
    {
        return compact('code', 'message', 'definite');
    }
}
