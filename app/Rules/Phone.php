<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A Saudi mobile, or another country's number with its code; an office may give a Saudi landline. */
class Phone implements ValidationRule
{
    public function __construct(private readonly bool $office = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $phone = is_scalar($value) ? (string) $value : '';
        $valid = $this->office ? PhoneNumber::isValidForOffice($phone) : PhoneNumber::isValid($phone);

        if (! $valid) {
            $fail($this->office ? 'validation.phone_office' : 'validation.phone_number')->translate();
        }
    }
}
