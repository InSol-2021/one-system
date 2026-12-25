<?php

namespace Tests\Unit;

use App\Rules\CallbackUrlPolicy;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class CallbackUrlPolicyTest extends TestCase
{
    private function passes(string $url): bool
    {
        return Validator::make(['u' => $url], ['u' => [new CallbackUrlPolicy()]])->passes();
    }

    public function test_https_is_always_accepted(): void
    {
        config(['app.allow_http_callbacks' => false]);

        $this->assertTrue($this->passes('https://portal.example.com/cas/callback'));
    }

    public function test_http_to_localhost_is_accepted_for_development(): void
    {
        config(['app.allow_http_callbacks' => false]);

        $this->assertTrue($this->passes('http://localhost:3000/callback'));
        $this->assertTrue($this->passes('http://127.0.0.1/callback'));
    }

    public function test_public_http_depends_on_policy_flag(): void
    {
        config(['app.allow_http_callbacks' => true]);
        $this->assertTrue($this->passes('http://portal.example.com:85/callback'));

        config(['app.allow_http_callbacks' => false]);
        $this->assertFalse($this->passes('http://portal.example.com:85/callback'));
    }

    public function test_non_http_schemes_are_rejected(): void
    {
        $this->assertFalse($this->passes('javascript:alert(1)'));
        $this->assertFalse($this->passes('ftp://example.com/file'));
    }

    /** Every user sees the address on their profile page. */
    public function test_an_address_with_a_user_name_or_password_is_rejected(): void
    {
        $this->assertFalse($this->passes('https://shop:s3cret@portal.example.com/callback'));
        $this->assertFalse($this->passes('https://s3cret@portal.example.com/callback'));
    }

    public function test_insecure_flag(): void
    {
        $this->assertTrue(CallbackUrlPolicy::isInsecure('http://example.com/cb'));
        $this->assertFalse(CallbackUrlPolicy::isInsecure('https://example.com/cb'));
        $this->assertFalse(CallbackUrlPolicy::isInsecure('http://localhost/cb'));
        $this->assertFalse(CallbackUrlPolicy::isInsecure(null));
    }
}
