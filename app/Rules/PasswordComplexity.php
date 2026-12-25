<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

class PasswordComplexity implements DataAwareRule, ValidationRule
{
    /** What our forms call the names of the person. */
    private const PERSON = ['username', 'email', 'first_name', 'last_name'];

    private const LOOKALIKES = [
        '@' => 'a', '4' => 'a', '3' => 'e', '1' => 'i', '!' => 'i', '0' => 'o', '$' => 's', '5' => 's', '7' => 't',
    ];

    private array $data = [];

    /** Name the account when the form does not contain all names of the person. */
    public function __construct(private readonly ?User $person = null)
    {
    }

    /** Laravel hands over all fields of the form. They may be malformed. */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The password must be text.');
            return;
        }

        // Check minimum length (8 characters)
        if (strlen($value) < 8) {
            $fail('Password must be at least 8 characters long.');
            return;
        }

        // bcrypt ignores everything after 72 bytes
        if (strlen($value) > 72) {
            $fail('Password must not be longer than 72 characters.');
            return;
        }

        // Check for at least one uppercase letter
        if (!preg_match('/[A-Z]/', $value)) {
            $fail('Password must contain at least one uppercase letter.');
            return;
        }

        // Check for at least one lowercase letter
        if (!preg_match('/[a-z]/', $value)) {
            $fail('Password must contain at least one lowercase letter.');
            return;
        }

        // Check for at least one number
        if (!preg_match('/[0-9]/', $value)) {
            $fail('Password must contain at least one number.');
            return;
        }

        // Check for at least one special character
        if (!preg_match('/[^A-Za-z0-9]/', $value)) {
            $fail('Password must contain at least one special character (!@#$%^&* etc.).');
            return;
        }

        if ($this->isEasyToGuess($value)) {
            $fail('This password is easy to guess: it is a common word or a name with a few numbers or symbols. Combine several words instead.');
            return;
        }

        // Check for repeated characters (more than 3 consecutive)
        if (preg_match('/(.)\1{3,}/', $value)) {
            $fail('Password cannot contain more than 3 consecutive identical characters.');
            return;
        }
    }

    /** Attackers try "P@ssw0rd2026!" first, although it meets all other rules. */
    private function isEasyToGuess(#[\SensitiveParameter] string $password): bool
    {
        $password = strtolower($password);
        $start = preg_replace('/[^a-z]+$/', '', $password);
        $core = preg_replace('/^[^a-z]+/', '', $start);
        // "4dmin1" is a word from its first character on, "1!admin1" is not.
        $words = array_map(fn ($text) => strtr($this->join($text), self::LOOKALIKES), [$start, $core]);

        return array_intersect([$password, ...$words], [...$this->names(), ...$this->commonPasswords()]) !== [];
    }

    /** The names of the person and of this application, whole and in parts. */
    private function names(): array
    {
        $person = $this->person?->only(self::PERSON) ?? array_intersect_key($this->data, array_flip(self::PERSON));
        $person = array_filter($person, is_string(...));
        $person['email'] = strstr($person['email'] ?? '', '@', true) ?: '';
        $names = [...$person, ($person['first_name'] ?? '') . ($person['last_name'] ?? ''), config('app.name')];

        return collect($names)
            ->flatMap(fn (string $name) => [$this->join($name), ...preg_split('/[^a-z]+/', strtolower($name))])
            ->filter()
            ->all();
    }

    private function join(string $text): string
    {
        return preg_replace('/[-_. ]/', '', strtolower($text));
    }

    private function commonPasswords(): array
    {
        return file(resource_path('security/common-passwords.txt'), FILE_IGNORE_NEW_LINES);
    }
}
