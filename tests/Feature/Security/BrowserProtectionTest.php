<?php

namespace Tests\Feature\Security;

use App\Livewire\Admin\ClientSystemsManager;
use App\Livewire\Admin\IpWhitelistManager;
use App\Livewire\Admin\UsersComponent;
use App\Livewire\User\UserDashboard;
use App\Models\AuditLog;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

/**
 * A browser blocks what the Content-Security-Policy of a page does not allow,
 * and nobody notices on the server. These tests read the policy and the page
 * like a browser does.
 */
class BrowserProtectionTest extends DatabaseTestCase
{
    /** Pages without parameters in the address; the test visits all of them. */
    private const NO_PAGES = ['downloads/', 'health', 'up', 'livewire/', 'api/', 'sso/'];

    #[DataProvider('visitors')]
    public function test_every_page_works_under_its_own_policy(?string $role): void
    {
        $this->createClientSystem();

        if ($role) {
            $this->signInAs($this->createUser(['role' => $role]));
        }

        $visited = 0;

        foreach (Route::getRoutes()->getRoutesByMethod()['GET'] as $route) {
            $uri = $route->uri();

            if (str_contains($uri, '{') || array_filter(self::NO_PAGES, fn ($start) => str_starts_with($uri, $start))) {
                continue;
            }

            $response = $this->get($uri);

            if ($response->isOk()) {
                $this->assertSame([], $this->blockedOn($response), "Blocked by the browser on /{$uri}");
                $visited++;
            }
        }

        $this->assertGreaterThan(20, $visited);
    }

    public static function visitors(): array
    {
        return ['a visitor' => [null], 'a user' => ['user'], 'an admin' => ['admin']];
    }

    public function test_pages_with_parameters_and_error_pages_work_under_their_policy(): void
    {
        foreach (['/auth/reset-password/token?email=a@example.test' => 200, '/docs/api/sso-validate' => null, '/no-such-page' => 404] as $uri => $status) {
            $response = $this->get($uri);

            if ($status) {
                $response->assertStatus($status);
            }

            $this->assertSame([], $this->blockedOn($response), "Blocked by the browser on {$uri}");
        }
    }

    public function test_dialogs_do_not_depend_on_blocked_scripts(): void
    {
        $admin = $this->createAdmin();
        $other = $this->createUser();
        $client = $this->createClientSystem();
        $this->signInAs($admin);

        $dialogs = [
            Livewire::test(UsersComponent::class)->call('openCreateModal'),
            Livewire::test(UsersComponent::class)->call('openEditModal', $other->id),
            Livewire::test(UsersComponent::class)->call('openDeleteModal', $other->id),
            Livewire::test(ClientSystemsManager::class)->call('startRegenerate', $client->id)
                ->set('regenerateReason', 'Planned yearly rotation')->call('regenerateCredentials')
                ->assertSee('Client Secret')->assertDontSee('Webhook Secret'),
            Livewire::test(IpWhitelistManager::class),
            Livewire::test(UserDashboard::class)->call('openEditModal', $client->id),
        ];

        foreach ($dialogs as $dialog) {
            $this->assertSame([], $this->inlineHandlers($dialog->html()), get_class($dialog->instance()));
        }
    }

    public function test_an_injected_script_does_not_run(): void
    {
        $first = $this->scriptSources($this->get('/auth/login'));
        $second = $this->scriptSources($this->get('/auth/login'));

        $this->assertNotContains("'unsafe-inline'", $first);
        $this->assertNotContains('*', $first);
        // A nonce that can be guessed is no protection.
        $this->assertNotSame($this->nonce($first), $this->nonce($second));
        $this->assertGreaterThanOrEqual(22, strlen($this->nonce($first)));
    }

    public function test_the_sign_in_page_can_load_recaptcha_when_it_is_enabled(): void
    {
        config(['recaptchav3.sitekey' => 'site-key', 'recaptchav3.secret' => 'secret']);

        $response = $this->get('/auth/login')->assertSee('recaptcha/api.js', false);

        $this->assertSame([], $this->blockedOn($response));
    }

    public function test_other_sites_can_neither_frame_a_page_nor_learn_its_address(): void
    {
        $response = $this->get('/auth/login');

        $this->assertSame(["'self'"], $this->sources($response, 'frame-ancestors'));
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_injected_markup_can_neither_load_plugins_nor_redirect_links_nor_use_devices(): void
    {
        $response = $this->get('/auth/login');

        $this->assertSame(["'none'"], $this->sources($response, 'object-src'));
        $this->assertSame(["'none'"], $this->sources($response, 'base-uri'));
        $this->assertStringContainsString('camera=()', $response->headers->get('Permissions-Policy'));
    }

    public function test_signed_in_pages_are_not_kept_by_browsers_or_proxies(): void
    {
        $this->signInAs($this->createAdmin());

        foreach (['/admin/users', '/user/profile', '/api/user', '/api/audit-logs'] as $uri) {
            $this->assertStringContainsString('no-store', $this->get($uri)->assertOk()->headers->get('Cache-Control'), $uri);
        }
    }

    public function test_names_are_shown_as_text(): void
    {
        $this->createClientSystem(['name' => '<img src=x onerror=alert(1)>']);
        AuditLog::record(['event_type' => 'test', 'action' => 'test', 'description' => '<img src=x onerror=alert(2)>', 'success' => true]);
        $this->signInAs($this->createAdmin());

        foreach (['/user/dashboard', '/admin/client-systems', '/admin/audit-logs', '/admin/dashboard'] as $uri) {
            $this->assertSame([], $this->inlineHandlers($this->get($uri)->assertOk()->getContent()), $uri);
        }
    }

    /** @return list<string> Everything on the page that a browser refuses under the policy of the page. */
    private function blockedOn(TestResponse $response): array
    {
        $html = $response->getContent();

        if (! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html') || $html === '') {
            return [];
        }

        $scripts = $this->scriptSources($response);
        $blocked = $this->inlineHandlers($html);

        foreach ($this->elements($html, '//script') as $script) {
            if ($script->getAttribute('nonce') === $this->nonce($scripts)) {
                continue;
            }

            if (! $script->hasAttribute('src')) {
                $blocked[] = 'inline script: ' . mb_substr(trim($script->textContent), 0, 60);
            } elseif (! $this->allows($scripts, $script->getAttribute('src'))) {
                $blocked[] = 'script ' . $script->getAttribute('src');
            }
        }

        foreach ($this->elements($html, '//link[@rel="stylesheet"]') as $link) {
            if (! $this->allows($this->sources($response, 'style-src'), $link->getAttribute('href'))) {
                $blocked[] = 'stylesheet ' . $link->getAttribute('href');
            }
        }

        return $blocked;
    }

    private function inlineHandlers(string $html): array
    {
        return array_map(
            fn (DOMElement $element) => 'handler on ' . mb_substr($element->ownerDocument->saveHTML($element), 0, 80),
            $this->elements($html, '//*[@*[starts-with(name(), "on")]] | //a[starts-with(@href, "javascript:")]')
        );
    }

    /** @return list<DOMElement> */
    private function elements(string $html, string $query): array
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return iterator_to_array((new DOMXPath($document))->query($query), false);
    }

    private function allows(array $sources, string $url): bool
    {
        $isOwn = str_starts_with($url, '/') || parse_url($url, PHP_URL_HOST) === parse_url(url('/'), PHP_URL_HOST);

        return ($isOwn && in_array("'self'", $sources, true))
            || array_filter($sources, fn ($source) => str_starts_with($source, 'https://') && str_starts_with($url, $source));
    }

    private function scriptSources(TestResponse $response): array
    {
        return $this->sources($response, 'script-src');
    }

    private function sources(TestResponse $response, string $directive): array
    {
        foreach (explode(';', (string) $response->headers->get('Content-Security-Policy')) as $part) {
            $words = preg_split('/\s+/', trim($part));

            if ($words[0] === $directive) {
                return array_slice($words, 1);
            }
        }

        $this->fail("The page has no {$directive} policy.");
    }

    private function nonce(array $sources): string
    {
        $nonces = preg_filter("/^'nonce-(.+)'$/", '$1', $sources);

        return reset($nonces) ?: $this->fail('The policy has no nonce.');
    }
}
