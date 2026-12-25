<?php

namespace Tests\Feature\Security;

use App\Models\AuditLog;
use App\Models\ClientSystem;
use App\Models\User;
use App\Services\SsoService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\DatabaseTestCase;

class RequestHandlingTest extends DatabaseTestCase
{
    public function test_api_errors_keep_their_status_when_debugging_is_off(): void
    {
        config(['app.debug' => false]);

        $this->postJson('/api/sso/token', [])->assertStatus(422)->assertJsonValidationErrors(['client_id', 'client_secret']);
        $this->post('/api/sso/token', [])->assertStatus(422);
        $this->getJson('/api/user')->assertStatus(401);
        $this->getJson('/api/no-such-thing')->assertStatus(404);
        $this->getJson('/api/login')->assertStatus(405);
    }

    public function test_an_unexpected_error_reveals_nothing(): void
    {
        config(['app.debug' => false]);
        $this->app->bind(SsoService::class, fn () => throw new RuntimeException('password of the database'));

        $reply = $this->postJson('/api/sso/token', []);

        $reply->assertStatus(500);
        $this->assertStringNotContainsString('password of the database', $reply->getContent());
    }

    /** @return array<string, array{string, string, array<string, mixed>}> */
    public static function malformedRequests(): array
    {
        $list = ['x' => ['y']];
        $new = ['password' => $list, 'password_confirmation' => $list];

        return [
            'a list as address in a reset link' => ['GET', '/auth/reset-password/abc?email[]=x', []],
            'a list as new password' => ['POST', '/auth/reset-password', ['token' => 'a', 'email' => 'a@example.test'] + $new],
            'a list as password of a new account' => ['POST', '/api/register', ['username' => 'somebody', 'email' => 'a@example.test'] + $new],
            'a list as captcha answer' => ['POST', '/api/register', [
                'username' => 'somebody', 'email' => 'a@example.test', 'g-recaptcha-response' => $list,
                'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
            ]],
            'invalid characters in a user name' => ['POST', '/auth/login', ['login' => "\xff\xfe", 'password' => 'x']],
            'a zero byte in a password' => ['POST', '/auth/login', ['login' => 'somebody', 'password' => "x\0"]],
            'invalid characters in a client ID' => ['POST', '/api/validate-token', ['client_id' => "\xff", 'client_secret' => 'x', 'token' => 'x']],
        ];
    }

    #[DataProvider('malformedRequests')]
    public function test_malformed_input_is_refused_instead_of_causing_an_error(string $method, string $uri, array $data): void
    {
        config(['auth.allow_self_registration' => true]);

        $status = $this->call($method, $uri, $data)->status();

        $this->assertThat($status, $this->logicalAnd($this->greaterThanOrEqual(200), $this->lessThan(500)));
        $this->assertGuest();
        $this->assertSame(0, User::where('email', 'a@example.test')->count());
    }

    public function test_a_zero_byte_typed_into_a_page_is_refused(): void
    {
        $this->signInAs($this->createAdmin());
        $page = $this->livewireState('/admin/users', 'admin.users-component');

        $this->callLivewire($page, 'openCreateModal', updates: ['search' => "a\0"])->assertStatus(400);
        $this->callLivewire($page, 'openCreateModal', updates: ['search' => 'Zoë 😀'])->assertOk();
    }

    public function test_a_forged_browser_name_does_not_keep_a_request_out_of_the_audit_log(): void
    {
        $user = $this->createUser();

        $this->post('/auth/login', ['login' => $user->username, 'password' => 'wrong'], ['User-Agent' => "Browser \xff"]);

        $entry = AuditLog::where(['user_id' => $user->id, 'action' => 'user_login_failed'])->sole();
        $this->assertStringStartsWith('Browser ', $entry->user_agent);
    }

    public function test_plain_http_is_redirected_to_https(): void
    {
        config(['app.force_https' => true]);

        $this->get('http://cas.example.test/auth/login?a=1')
            ->assertStatus(308)
            ->assertRedirect('https://cas.example.test/auth/login?a=1');
        // Docker and load balancers ask without TLS.
        $this->get('http://cas.example.test/up')->assertOk();
        $this->get('http://cas.example.test/health')->assertOk();
    }

    /**
     * Docker restarts nothing and the deploy scripts wait for this answer. During
     * an outage of the database it must say which part is missing.
     */
    public function test_the_health_checks_tell_the_application_from_its_database(): void
    {
        config([
            'database.connections.unreachable' => ['host' => '127.0.0.1', 'port' => 1, 'password' => 'database-password'] + config('database.connections.pgsql'),
            'session.driver' => 'database',
            'session.connection' => 'unreachable',
        ]);

        $this->get('/health')->assertOk()->assertJson(['status' => 'healthy']);
        $this->get('/health/database')->assertOk()->assertJson(['database' => 'connected']);

        $default = config('database.default');
        config(['database.default' => 'unreachable']);
        $reply = $this->get('/health/database')->assertStatus(500);
        config(['database.default' => $default]);

        $this->assertSame(['status', 'database', 'timestamp'], array_keys($reply->json()));
        $this->assertSame('disconnected', $reply->json('database'));
    }

    public function test_redis_is_only_reported_as_connected_when_it_is_used(): void
    {
        $this->get('/health/redis')->assertOk()->assertJson(['redis' => 'not_configured']);
    }

    public function test_the_redirect_to_https_never_leads_to_another_site(): void
    {
        config(['app.force_https' => true]);

        // A browser reads "//evil.test/login" as the address of another site.
        $this->get('http://cas.example.test//evil.test/login')->assertRedirect('https://cas.example.test/evil.test/login');
    }

    /** A redirect would work, so nobody would notice that the secret travels unprotected. */
    public function test_a_client_system_calling_without_https_is_refused_instead_of_redirected(): void
    {
        config(['app.force_https' => true]);

        $this->post('http://cas.example.test/api/validate-token', ['client_id' => 'a', 'client_secret' => 'b', 'token' => 'c'])
            ->assertForbidden()
            ->assertJson(['message' => 'This address must be called with https://.']);
    }

    public function test_a_form_sent_without_the_token_of_the_page_is_refused(): void
    {
        $this->enforceCsrf();
        $user = $this->createUser();

        $this->signInAs($user)->post('/auth/logout')->assertStatus(419);

        $this->assertNotNull($this->signedInUser());
    }

    public function test_a_page_behind_a_tls_proxy_is_not_redirected_again(): void
    {
        config(['app.force_https' => true]);
        // Every real request starts without this. In a test process it is left
        // over from the previous request.
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);

        $this->get('http://cas.example.test/auth/login', ['X-Forwarded-Proto' => 'https'])
            ->assertOk()
            ->assertHeader('Strict-Transport-Security');
    }

    public function test_a_database_that_does_not_answer_blocks_a_request_only_briefly(): void
    {
        // Accepts connections, but never says anything.
        $silent = stream_socket_server('tcp://127.0.0.1:0');
        [$host, $port] = explode(':', stream_socket_get_name($silent, false));
        config(['database.connections.silent' => ['url' => null, 'host' => $host, 'port' => $port] + config('database.connections.pgsql')]);
        $start = microtime(true);

        try {
            DB::connection('silent')->select('select 1');
            $this->fail('The server cannot have answered.');
        } catch (QueryException) {
            $this->assertLessThan(8, microtime(true) - $start);
        }
    }

    public function test_only_the_configured_proxies_may_name_the_sender(): void
    {
        config(['trustedproxy.proxies' => '203.0.113.5']);
        Route::get('/sender', fn (Request $request) => $request->ip());
        $forged = ['X-Forwarded-For' => '198.51.100.1'];

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])->get('/sender', $forged)->assertContent('198.51.100.1');
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->get('/sender', $forged)->assertContent('10.0.0.5');
    }

    /** The setting is what docker/entrypoint.sh enters: the container's own networks. */
    public function test_a_visitor_in_the_own_network_cannot_choose_the_address(): void
    {
        config(['trustedproxy.proxies' => '127.0.0.1/8,::1/128,172.18.0.2/16']);
        Route::get('/sender', fn (Request $request) => $request->ip());

        // The proxy on the same computer reaches the container through 172.18.0.1
        // and has added the real address at the end.
        $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.1'])
            ->get('/sender', ['X-Forwarded-For' => '1.2.3.4, 192.168.1.77'])
            ->assertContent('192.168.1.77');
    }

    /** @return array<string, array{array<string, string>}> */
    public static function otherSites(): array
    {
        return [
            'another site' => [['Origin' => 'https://evil.test']],
            'another port on this host' => [['Origin' => 'http://localhost:9101']],
            'a sandboxed page' => [['Origin' => 'null']],
            'a browser without an Origin header' => [['Sec-Fetch-Site' => 'cross-site']],
            'only a Referer header' => [['Referer' => 'https://evil.test/page']],
        ];
    }

    #[DataProvider('otherSites')]
    public function test_another_site_cannot_use_the_session_of_a_signed_in_admin(array $headers): void
    {
        $this->signInAs($this->createAdmin());

        $this->createClientThroughApi($headers)->assertStatus(403);

        $this->assertFalse(ClientSystem::where('name', 'Forged')->exists());
    }

    public function test_a_page_of_another_site_cannot_read_a_reply(): void
    {
        $this->signInAs($this->createUser());

        // The browser keeps a reply without this header from the page.
        $this->getJson('/api/user', ['Origin' => 'https://evil.test'])
            ->assertOk()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_own_pages_and_scripts_can_use_the_management_api(): void
    {
        $this->signInAs($this->createAdmin());

        $this->createClientThroughApi(['Origin' => url('/'), 'Sec-Fetch-Site' => 'same-origin'], 'From a page')->assertCreated();
        $this->createClientThroughApi([], 'From a script')->assertCreated();
    }

    public function test_only_client_applications_can_sign_a_user_out(): void
    {
        $this->createClientSystem(['callback_url' => 'https://shop.example.test/auth/callback']);
        $this->createClientSystem(['callback_url' => 'https://former.example.test/callback', 'is_active' => false]);
        $this->signInAs($this->createUser());

        foreach (['https://evil.test', 'https://former.example.test', 'http://shop.example.test'] as $origin) {
            $this->logoutFrom($origin)->assertStatus(403);
        }
        $this->assertNotNull($this->signedInUser());

        $this->logoutFrom('https://shop.example.test')->assertOk();
        $this->assertNull($this->signedInUser());
    }

    public function test_client_applications_cannot_use_the_management_api(): void
    {
        $this->createClientSystem(['callback_url' => 'https://shop.example.test/auth/callback']);
        $this->signInAs($this->createAdmin());

        $this->createClientThroughApi(['Origin' => 'https://shop.example.test'])->assertStatus(403);
    }

    public function test_requests_with_a_client_secret_do_not_depend_on_the_origin(): void
    {
        $client = $this->createClientSystem();
        $user = $this->createUser();

        $this->postJson('/api/sso/token', [
            'client_id' => $client->client_id,
            'client_secret' => 'client-secret',
            'username' => $user->username,
        ], ['Origin' => 'https://anywhere.test'])->assertOk();
    }

    private function createClientThroughApi(array $headers, string $name = 'Forged'): TestResponse
    {
        return $this->postJson('/api/client-systems', [
            'name' => $name,
            'description' => 'Test',
            'callback_url' => 'https://evil.test/callback',
        ], $headers);
    }

    private function logoutFrom(string $origin): TestResponse
    {
        $this->nextRequest();

        return $this->postJson('/api/logout', [], ['Origin' => $origin]);
    }

    private function signedInUser(): ?User
    {
        $this->nextRequest();

        return Auth::user();
    }
}
