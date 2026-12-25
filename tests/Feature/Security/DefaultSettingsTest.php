<?php

namespace Tests\Feature\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\Process\Process;

/** What a new production server gets when nobody changes the settings. */
class DefaultSettingsTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function installations(): array
    {
        return [
            'set up from the example file' => ['.env.example'],
            'only the two keys are set' => ['.env.testing'],
        ];
    }

    #[DataProvider('installations')]
    public function test_a_new_server_is_safe_without_further_settings(string $envFile): void
    {
        $config = $this->configOf($envFile);

        $this->assertFalse($config['app']['debug']);
        $this->assertFalse($config['auth']['allow_self_registration']);
        $this->assertSame([true, true, true, 'lax'], [
            $config['session']['secure'],
            $config['session']['http_only'],
            $config['session']['encrypt'],
            $config['session']['same_site'],
        ]);
        $this->assertStringStartsWith('__Host-', $config['session']['cookie']);
        $this->assertSame([], $config['cors']['allowed_origins']);
        // Otherwise visitors in the same network could pretend to have another address.
        $proxies = explode(',', $config['trustedproxy']['proxies']);
        $this->assertSame(['127.0.0.1', '::1'], array_values(array_filter(
            ['127.0.0.1', '::1', '10.1.2.3', '172.18.0.1', '192.168.1.77', '203.0.113.5', '2001:db8::1'],
            fn (string $address) => IpUtils::checkIp($address, $proxies)
        )));
        // Empty text instead of null would stop the nightly clean-up.
        $this->assertSame(['sso_tokens' => null, 'audit_logs' => null], $config['retention']);
    }

    /** @return array<string, array{array<string, string>}> */
    public static function settingsThatExcludeTheHostPrefix(): array
    {
        return [
            'the cookie also travels without HTTPS' => [['SESSION_SECURE_COOKIE' => 'false']],
            'the cookie is valid for several subdomains' => [['SESSION_DOMAIN' => '.example.test']],
            'the cookie is valid for one folder' => [['SESSION_PATH' => '/cas']],
        ];
    }

    /** A browser drops a cookie called __Host-… in these cases, and nobody could sign in. */
    #[DataProvider('settingsThatExcludeTheHostPrefix')]
    public function test_the_name_of_the_cookie_fits_the_other_settings(array $settings): void
    {
        $this->assertStringStartsNotWith('__Host-', $this->configOf('.env.example', $settings)['session']['cookie']);
    }

    public function test_not_every_site_can_be_allowed(): void
    {
        $config = $this->configOf('.env.testing', ['CORS_ALLOWED_ORIGINS' => '*, https://shop.example.test']);

        $this->assertSame(['https://shop.example.test'], $config['cors']['allowed_origins']);
    }

    /**
     * Starts the application like a server does. The settings are read once,
     * at the start, and this process already has those of the tests.
     */
    private function configOf(string $envFile, array $variables = []): array
    {
        $start = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->loadEnvironmentFrom($argv[1]);
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            echo json_encode(config()->all());
            PHP;
        $inherited = array_fill_keys(array_keys(getenv() + $_ENV), false);
        $process = new Process([PHP_BINARY, '-r', $start, '--', $envFile], dirname(__DIR__, 3), $variables + [
            'APP_ENV' => 'production',
            'APP_CONFIG_CACHE' => '/no-such-file',
            'PATH' => getenv('PATH'),
        ] + $inherited);

        return json_decode($process->mustRun()->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
