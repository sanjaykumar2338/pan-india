<?php

namespace App\Services\Courier;

/** Never persist or display courier response text, even when it looks harmless. */
final class WarehouseError
{
    public static function message(mixed $response, int $status): string
    {
        $text = is_array($response) ? json_encode(array_intersect_key($response, array_flip(['error', 'errors', 'message', 'remark', 'detail']))) : (string) $response;
        return match (true) {
            in_array($status, [401, 403], true), (bool) preg_match('/authori[sz]|authentication|invalid token|token decode|credential/i', $text) => 'Delhivery rejected authentication. Verify the configured credentials and environment.',
            (bool) preg_match('/pin.?code|\bpin\b|postal/i', $text) => 'Delhivery rejected the pincode. Check the six-digit pincode and courier coverage.',
            (bool) preg_match('/phone|mobile/i', $text) => 'Delhivery rejected the phone number. Enter a valid ten-digit mobile number.',
            (bool) preg_match('/already|duplicate|already exists/i', $text), $status === 409 => 'Delhivery reports a duplicate warehouse. Verify and link the existing warehouse; do not create another.',
            (bool) preg_match('/doesn.t exist|not found/i', $text) => 'Delhivery could not find this warehouse. Verify its exact registered name.',
            (bool) preg_match('/address/i', $text) => 'Delhivery rejected the address. Check the complete pickup address.',
            (bool) preg_match('/name/i', $text) => 'Delhivery rejected the warehouse name. Check the registered warehouse details.',
            default => 'Delhivery did not confirm the warehouse operation. Review the details or contact Delhivery support.',
        };
    }
}
