<?php

namespace Tests\Feature\Security;

use App\Models\IpWhitelist;
use Tests\DatabaseTestCase;

/** The page shows what One System really does, not what somebody once typed in. */
class SsoSettingsPageTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->signInAs($this->createAdmin());
    }

    public function test_it_shows_the_lifetimes_in_force(): void
    {
        config(['jwt.redeem_ttl' => 120, 'jwt.ttl' => 5400]);

        $this->get('/admin/sso-settings')->assertOk()
            ->assertSee('2 minutes')
            ->assertSee('1 hour 30 minutes');
    }

    public function test_it_shows_who_can_reach_the_token_endpoints(): void
    {
        $this->get('/admin/sso-settings')->assertSee('Any address');

        IpWhitelist::create(['ip_address' => '203.0.113.7', 'description' => 'Shop', 'is_active' => true]);
        $this->nextRequest();

        $this->get('/admin/sso-settings')->assertDontSee('Any address')->assertSee('1 active rule');
    }

    public function test_it_warns_when_tokens_may_travel_unencrypted(): void
    {
        config(['app.allow_http_callbacks' => true]);
        $this->get('/admin/sso-settings')->assertSee('Allowed');

        config(['app.allow_http_callbacks' => false]);
        $this->nextRequest();
        $this->get('/admin/sso-settings')->assertDontSee('Allowed')->assertSee('Refused');
    }
}
