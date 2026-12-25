<?php

namespace Tests\Feature\Security;

use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

/**
 * Visits every route without the needed rights. A new route is refused by
 * these tests until it is protected, or listed here as meant for everybody.
 */
class RouteProtectionTest extends DatabaseTestCase
{
    /** What visitors may open. Everything else needs a signed-in user. */
    private const PUBLIC = [
        'GET /', 'GET welcome', 'GET docs', 'GET docs/*', 'GET downloads/*',
        'GET up', 'GET health', 'GET health/*',
        'GET auth/login', 'POST auth/login', 'GET auth/logout', 'POST auth/logout',
        'GET auth/2fa', 'POST auth/2fa/verify',
        'GET auth/forgot-password', 'POST auth/forgot-password',
        'GET auth/reset-password/{token}', 'POST auth/reset-password',
        'POST api/login', 'POST api/logout', 'POST api/register',
        // These two need a client secret or lead to the sign-in page.
        'POST api/sso/token', 'POST api/sso/validate', 'POST api/validate-token', 'GET sso/login',
        // Livewire: its components check the user themselves (LivewireAuthorizationTest).
        'GET livewire/*', 'POST livewire/*',
    ];

    public function test_every_other_route_needs_a_signed_in_user(): void
    {
        $checked = 0;

        foreach ($this->protectedRoutes() as [$method, $route]) {
            $this->json($method, $this->addressOf($route))->assertStatus(401, "{$method} {$route->uri()}");
            $checked++;
        }

        $this->assertGreaterThan(30, $checked);
    }

    public function test_management_routes_need_an_administrator(): void
    {
        $this->signInAs($this->createUser());
        $refused = [];

        foreach ($this->protectedRoutes() as [$method, $route]) {
            if ($this->json($method, $this->addressOf($route))->status() === 403) {
                $refused[] = "{$method} {$route->uri()}";
            }
        }

        // What an ordinary user can reach: the own pages and nothing else.
        $open = array_diff(array_map(fn ($entry) => "{$entry[0]} {$entry[1]->uri()}", $this->protectedRoutes()), $refused);

        $this->assertEqualsCanonicalizing([
            'GET user/dashboard', 'GET user/profile', 'GET user/profile-livewire', 'GET user/email/confirm/{token}',
            'GET api/user', 'GET api/user/dashboard',
            'POST api/user/link-client-system',
            'POST api/user/login-client-system/{clientSystemId}',
            'DELETE api/user/unlink-client-system/{clientSystemId}',
        ], $open);
    }

    public function test_trying_to_open_the_admin_area_is_recorded(): void
    {
        $user = $this->createUser();
        $this->signInAs($user);

        $this->get('/admin/users')->assertForbidden();
        $this->getJson('/api/client-systems')->assertForbidden();

        // Once in a while is enough. Otherwise anybody could fill the log.
        $this->assertSame(['admin_access_refused'], $this->auditedActions($user));

        $this->travel(11)->minutes();
        $this->get('/admin/users')->assertForbidden();
        $this->assertCount(2, $this->auditedActions($user));
    }

    /** @return array<string, array{string, int}> */
    public static function formsForVisitors(): array
    {
        return [
            'registration' => ['/api/register', 5],
            'asking for a reset link' => ['/auth/forgot-password', 5],
            'setting a new password' => ['/auth/reset-password', 10],
        ];
    }

    #[DataProvider('formsForVisitors')]
    public function test_forms_for_visitors_have_a_limit(string $uri, int $allowed): void
    {
        // One IPv6 connection usually comes with all addresses that start like this.
        $post = fn (string $address, string $form = '') => $this->withServerVariables(['REMOTE_ADDR' => $address])->post($form ?: $uri);

        for ($i = 0; $i < $allowed; $i++) {
            $this->assertNotSame(429, $post("2001:db8:0:1::{$i}")->status());
        }

        $post('2001:db8:0:1:ffff::1')->assertTooManyRequests();
        $this->assertNotSame(429, $post('2001:db8:0:2::1')->status());

        // The other forms still work for this visitor.
        foreach (array_diff(array_column(self::formsForVisitors(), 0), [$uri]) as $other) {
            $this->assertNotSame(429, $post('2001:db8:0:1::1', $other)->status(), $other);
        }
    }

    /** @return list<array{string, RegisteredRoute}> */
    private function protectedRoutes(): array
    {
        $routes = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                if (! \Illuminate\Support\Str::is(self::PUBLIC, "{$method} {$route->uri()}")) {
                    $routes[] = [$method, $route];
                }
            }
        }

        return $routes;
    }

    private function addressOf(RegisteredRoute $route): string
    {
        return '/' . preg_replace('/\{[^}]+\}/', '1', $route->uri());
    }
}
