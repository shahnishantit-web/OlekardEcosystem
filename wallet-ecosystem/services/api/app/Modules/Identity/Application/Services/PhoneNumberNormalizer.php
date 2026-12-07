<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Services;

use Illuminate\Validation\ValidationException;

/** Canonicalizes phone input at registration boundaries without guessing foreign country codes. */
final class PhoneNumberNormalizer
{
    public function normalize(string $input): string
    {
        $phone = preg_replace('/[\s().-]+/', '', trim($input)) ?? '';
        if (str_starts_with($phone, '00')) {
            $phone = '+'.substr($phone, 2);
        } elseif (preg_match('/^\d{8}$/', $phone) === 1) {
            // Botswana is the POC default for local-format subscriber numbers.
            $phone = '+267'.$phone;
        } elseif (preg_match('/^267\d{8}$/', $phone) === 1) {
            $phone = '+'.$phone;
        } elseif ($phone !== '' && ! str_starts_with($phone, '+') && ctype_digit($phone)) {
            throw ValidationException::withMessages([
                'phone' => 'Include the country calling code for this number.',
            ]);
        }

        if (preg_match('/^\+[1-9][0-9]{7,14}$/', $phone) !== 1) {
            throw ValidationException::withMessages([
                'phone' => 'Enter a valid phone number with its country calling code.',
            ]);
        }

        return $phone;
    }
}
