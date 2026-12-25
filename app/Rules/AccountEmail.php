<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The email address of an account. Client systems recognise people by it, so one
 * that only looks like the address of somebody else is refused: accents, letters
 * of other alphabets and quotation marks. A domain with such letters can be
 * entered in its technical form (xn--...).
 */
class AccountEmail implements ValidationRule
{
    /** What browsers accept in <input type="email">. */
    private const PATTERN = '/^[a-z0-9.!#$%&\'*+\/=?^_`{|}~-]+@[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/iD';

    /** @param  string|null  $current  An address that the account already has stays valid. */
    public function __construct(private readonly ?string $current = null)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && $this->current !== null && mb_strtolower($value) === mb_strtolower($this->current)) {
            return;
        }

        if (! is_string($value) || ! preg_match(self::PATTERN, $value)) {
            $fail('Enter an email address such as name@example.com, without accents or special letters.');
        }
    }
}
