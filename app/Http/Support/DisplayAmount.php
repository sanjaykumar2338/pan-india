<?php

namespace App\Http\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class DisplayAmount
{
    public static function format(int|string|null $minor): string
    {
        if ($minor === null) {
            return '';
        }

        $digits = str_pad((string) $minor, 3, '0', STR_PAD_LEFT);

        return substr($digits, 0, -2).'.'.substr($digits, -2);
    }

    /** Accept a decimal form input while keeping existing integer request contracts. */
    public static function read(Request $request, string $field, string $internal, array $range = [], bool $nullable = false): void
    {
        if (! $request->has($field)) {
            return;
        }

        $data = $request->validate([
            $field => [$nullable ? 'nullable' : 'required', 'numeric', 'regex:/^\d+(?:\.\d{1,2})?$/D', ...$range],
        ]);
        $amount = $data[$field] ?? null;
        if ($amount === null) {
            $request->merge([$internal => null]);

            return;
        }

        [$whole, $fraction] = array_pad(explode('.', (string) $amount), 2, '');
        $minor = ltrim($whole.str_pad($fraction, 2, '0'), '0') ?: '0';
        if (filter_var($minor, FILTER_VALIDATE_INT) === false) {
            throw ValidationException::withMessages([$field => 'The amount is too large.']);
        }

        $request->merge([$internal => (int) $minor]);
    }
}
