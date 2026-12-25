<?php

namespace Tests\Unit;

use App\Services\RecaptchaVerifier;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RecaptchaVerifierTest extends TestCase
{
    private function configure(array $overrides = []): void
    {
        config(['recaptchav3' => array_merge([
            'origin' => 'https://www.google.com/recaptcha',
            'sitekey' => 'site-key',
            'secret' => 'secret-key',
            'enabled' => null,
            'min_score' => 0.5,
        ], $overrides)]);
    }

    public function test_disabled_when_keys_missing(): void
    {
        $this->configure(['sitekey' => '', 'secret' => '']);

        $verifier = new RecaptchaVerifier();
        $this->assertFalse($verifier->enabled());
        $this->assertTrue($verifier->verify(null, 'login'));
    }

    public function test_enabled_flag_overrides_key_detection(): void
    {
        $this->configure(['enabled' => 'false']);
        $this->assertFalse((new RecaptchaVerifier())->enabled());
    }

    public function test_missing_token_fails_when_enabled(): void
    {
        $this->configure();
        Http::fake();

        $this->assertFalse((new RecaptchaVerifier())->verify('', 'login'));
        Http::assertNothingSent();
    }

    public function test_valid_token_with_good_score_passes(): void
    {
        $this->configure();
        Http::fake(['*' => Http::response(['success' => true, 'action' => 'login', 'score' => 0.9])]);

        $this->assertTrue((new RecaptchaVerifier())->verify('token', 'login', '1.2.3.4'));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function refusals(): array
    {
        return [
            'low score' => [['success' => true, 'action' => 'login', 'score' => 0.1]],
            'a token for another form' => [['success' => true, 'action' => 'register', 'score' => 0.9]],
            'invalid key' => [['success' => false, 'error-codes' => ['invalid-input-secret']]],
        ];
    }

    #[DataProvider('refusals')]
    public function test_a_doubtful_answer_fails(array $answer): void
    {
        $this->configure();
        Http::fake(['*' => Http::response($answer)]);

        $this->assertFalse((new RecaptchaVerifier())->verify('token', 'login'));
    }

    public function test_network_failure_fails_closed(): void
    {
        $this->configure();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));

        $this->assertFalse((new RecaptchaVerifier())->verify('token', 'login'));
    }
}
