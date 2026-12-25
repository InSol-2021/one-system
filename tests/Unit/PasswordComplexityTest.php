<?php

namespace Tests\Unit;

use App\Rules\PasswordComplexity;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordComplexityTest extends TestCase
{
    /** @return array<string, array{string, bool}> */
    public static function passwords(): array
    {
        return [
            'eight characters of every kind' => ['Horse-7a', true],
            'seven characters' => ['Horse-7', false],
            'no capital letter' => ['horse-7a', false],
            'no small letter' => ['HORSE-7A', false],
            'no number' => ['Horse-aa', false],
            'no symbol' => ['Horse77a', false],
            'a symbol of another alphabet' => ['Horse7aß', true],
            'the same character four times' => ['Horse-7aaaa', false],
            'a common word with a number and a symbol' => ['Password1!', false],
            'other characters instead of letters' => ['P@ssw0rd#2026', false],
            'a common word at the end' => ['2026!Welcome', false],
            'a row of keys' => ['Qwerty@123', false],
            'hardly any letters' => ['Aa123456!', false],
            'a common password that is no word' => ['!QAZ2wsx', false],
            'two words' => ['Kettle-Moon-42', true],
            // bcrypt reads 72 bytes. The rest would count for nothing.
            '72 bytes' => ['Horse-7' . str_repeat('abcde', 13), true],
            '73 bytes' => ['Horse-7' . str_repeat('abcde', 13) . 'x', false],
        ];
    }

    #[DataProvider('passwords')]
    public function test_only_strong_passwords_are_accepted(string $password, bool $accepted): void
    {
        $validator = Validator::make(['password' => $password], ['password' => [new PasswordComplexity()]]);

        $this->assertSame($accepted, $validator->passes());
    }

    public function test_the_name_of_the_application_is_no_password(): void
    {
        config(['app.name' => 'Zubi Portal']);

        $this->assertFalse($this->accepts('Zubiportal@1'));
    }

    public function test_the_names_of_the_person_are_no_password(): void
    {
        $person = ['username' => 'zuberi.k', 'email' => 'zubedah-o@example.test', 'first_name' => 'Zuberi', 'last_name' => 'Kimathi'];

        foreach (['Zuberi@123', 'Kimathi#26', 'ZuberiKimathi1!', 'Zuberi.K-2026', 'Zubedah_O!7', 'Zubedah@123'] as $password) {
            $this->assertFalse($this->accepts($password, $person), $password);
            $this->assertTrue($this->accepts($password), "{$password}, chosen by somebody else");
        }
    }

    public function test_malformed_names_do_no_harm(): void
    {
        $this->assertTrue($this->accepts('Kettle-Moon-42', ['username' => ['x'], 'email' => null, 'first_name' => 7, 'last_name' => 'ज्ञान']));
    }

    private function accepts(string $password, array $person = []): bool
    {
        return Validator::make(['password' => $password] + $person, ['password' => [new PasswordComplexity()]])->passes();
    }
}
