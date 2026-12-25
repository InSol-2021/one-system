<?php

namespace Tests\Feature\Security;

use App\Models\AuditLog;
use App\Models\SecuritySetting;
use App\Models\User;
use App\Services\AuthService;
use App\Support\SignInLimits;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Hashing\BcryptHasher;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\DatabaseTestCase;

class SignInLimitsTest extends DatabaseTestCase
{
    public function test_five_wrong_passwords_lock_the_account_for_the_configured_time(): void
    {
        SecuritySetting::updateSetting('lockout_duration', 45);
        $user = $this->createUser();

        $this->failTimes($user->username, 5);

        $this->signIn($user->username)->assertStatus(423)->assertJson(['remaining_minutes' => 45]);

        $this->travel(46)->minutes();
        $this->signIn($user->username)->assertOk();
    }

    #[DataProvider('storedDurations')]
    public function test_a_stored_time_that_makes_no_sense_is_corrected(int $stored, int $minutes): void
    {
        SecuritySetting::updateSetting('lockout_duration', $stored);

        $this->failTimes('somebody', 5);

        $this->signIn('somebody')->assertStatus(423)->assertJson(['remaining_minutes' => $minutes]);
    }

    /** @return array<string, array{int, int}> */
    public static function storedDurations(): array
    {
        return ['no lock at all' => [0, 5], 'months' => [100000, 1440]];
    }

    public function test_another_spelling_gives_no_new_attempts(): void
    {
        $user = $this->createUser(['username' => 'maya']);

        foreach (['maya', 'Maya', 'MAYA', 'mAyA', 'maYa'] as $spelling) {
            $this->failTimes($spelling, 1);
        }

        $this->signIn('maya')->assertStatus(423);
    }

    public function test_a_lock_and_the_attempts_during_it_are_audited(): void
    {
        $this->failTimes('somebody', 5);
        $this->signIn('somebody');

        $this->assertSame(
            ['account_locked_failed_attempts', 'login_attempt_while_locked'],
            AuditLog::where('event_type', 'account_locked')->orderBy('id')->pluck('action')->all()
        );
    }

    public function test_nobody_can_fill_the_audit_log_with_attempts_during_a_lock(): void
    {
        $this->failTimes('somebody', 5);
        $recorded = fn () => AuditLog::where('action', 'login_attempt_while_locked')->count();

        foreach (range(1, 20) as $ignored) {
            $this->signIn('somebody')->assertStatus(423);
        }
        $this->assertSame(1, $recorded());

        $this->travel(11)->minutes();
        $this->signIn('somebody')->assertStatus(423);
        $this->assertSame(2, $recorded());
    }

    /** People sometimes type their password into the wrong field. */
    public function test_a_password_typed_as_user_name_is_not_kept(): void
    {
        $user = $this->createUser(['username' => 'maya']);

        $this->failTimes('My-Secret-Word-9', 5);
        $this->signIn('My-Secret-Word-9');
        $this->failTimes('Maya', 1);

        $log = AuditLog::all()->toJson();
        $this->assertStringNotContainsStringIgnoringCase('secret-word', $log);
        $this->assertStringContainsString('"login":"maya"', $log);
    }

    /** Several requests sent at the same moment have all passed the first look at the lock. */
    public function test_a_lock_that_another_request_sets_meanwhile_counts_at_once(): void
    {
        $user = $this->createUser();
        $others = 0;
        // The first thing a request looks up is whether the name is locked.
        Event::listen(CacheMissed::class, function () use ($user, &$others) {
            if ($others++ === 0) {
                foreach (range(1, 5) as $ignored) {
                    $request = new SignInLimits($user->username, request());
                    $request->take();
                    $request->failed();
                }
            }
        });

        $this->signIn($user->username)->assertStatus(423);

        $this->assertGreaterThan(0, $others);
    }

    /** @return array<string, array{array<string, mixed>|null}> */
    public static function accountsThatCannotSignIn(): array
    {
        return [
            'the password is wrong' => [[]],
            'there is no such account' => [null],
            'the account is switched off' => [['is_active' => false]],
            'the password was stored by a system that PHP cannot read' => [['password' => str_repeat('ab', 64) . '.5a5b']],
            'the password was stored by another program' => [['password' => '$2b$04$7lP6CU9sHOTcsVsF8bWQ7O7Q7FGMMe/7xDVf1V5n4Ex9CxYH3v4qS']],
        ];
    }

    /** Checking a password takes long. A quick answer would tell that nothing was checked. */
    #[DataProvider('accountsThatCannotSignIn')]
    public function test_the_reply_takes_as_long_for_every_name(?array $account): void
    {
        if ($account !== null) {
            $user = $this->createUser(['username' => 'maya']);
            DB::table('cas_user.users')->where('id', $user->id)->update($account + ['last_name' => 'Maya']);
        }
        $hasher = new class(['rounds' => 4]) extends BcryptHasher
        {
            public int $computed = 0;

            public function make(#[\SensitiveParameter] $value, array $options = [])
            {
                $this->computed++;

                return parent::make($value, $options);
            }

            public function check(#[\SensitiveParameter] $value, $hashedValue, array $options = [])
            {
                $this->computed++;

                return parent::check($value, $hashedValue, $options);
            }
        };
        Hash::extend('counting', fn () => $hasher);
        config(['hashing.driver' => 'counting']);

        $this->attempt('maya', 'Wrong-Horse-7')->assertStatus(401);

        $this->assertSame(1, $hasher->computed);
    }

    #[DataProvider('prefixesOfOtherPrograms')]
    public function test_passwords_stored_by_other_programs_still_work(string $prefix): void
    {
        $user = $this->createUser();
        DB::table('cas_user.users')->where('id', $user->id)->update([
            'password' => substr_replace($user->password, $prefix, 0, 4),
        ]);

        $this->attempt($user->username, 'Wrong-Horse-7')->assertStatus(401);
        $this->signIn($user->username)->assertOk();
    }

    /** @return array<string, array{string}> */
    public static function prefixesOfOtherPrograms(): array
    {
        return ['Node.js or Python' => ['$2b$'], 'very old' => ['$2a$']];
    }

    public function test_a_password_is_never_part_of_an_error_report(): void
    {
        ini_set('zend.exception_ignore_args', '0');
        DB::connection()->beforeExecuting(fn () => throw new RuntimeException('database down'));

        try {
            app(AuthService::class)->login('maya', self::PASSWORD, request());
            $this->fail('The database cannot have answered.');
        } catch (RuntimeException $e) {
            // Long values are cut off after 15 characters.
            $this->assertStringNotContainsString(substr(self::PASSWORD, 0, 12), $e->getTraceAsString());
        } finally {
            ini_set('zend.exception_ignore_args', '1');
        }
    }

    public function test_a_form_error_does_not_reset_the_count(): void
    {
        $user = $this->createUser();

        $this->failTimes($user->username, 4);
        $this->post('/auth/login', ['login' => $user->username, 'password' => ''])->assertSessionHasErrors('password');
        $this->failTimes($user->username, 1);

        $this->signIn($user->username)->assertStatus(423);
    }

    public function test_a_successful_sign_in_resets_the_count(): void
    {
        $user = $this->createUser();

        $this->failTimes($user->username, 4);
        $this->signIn($user->username)->assertOk();
        $this->failTimes($user->username, 4);

        $this->signIn($user->username)->assertOk();
    }

    public function test_the_lock_looks_the_same_for_an_unknown_account(): void
    {
        $user = $this->createUser();

        $this->failTimes($user->username, 5);
        $this->failTimes('nobody-by-this-name', 5);

        $known = $this->signIn($user->username);
        $unknown = $this->signIn('nobody-by-this-name');

        $this->assertSame($known->getStatusCode(), $unknown->getStatusCode());
        $this->assertSame($known->json(), $unknown->json());
    }

    public function test_the_sign_in_form_explains_the_lock(): void
    {
        $user = $this->createUser();
        $this->failTimes($user->username, 5);

        $this->post('/auth/login', ['login' => $user->username, 'password' => self::PASSWORD])
            ->assertRedirect('/auth/login')
            ->assertSessionHasErrors(['error' => 'Too many failed sign-in attempts. Please try again in 30 minute(s).']);

        $this->assertNull($this->signedInUser());
    }

    public function test_one_address_cannot_try_many_accounts(): void
    {
        config(['auth.sign_in.failures_per_address' => 6]);
        $user = $this->createUser();

        foreach (range(1, 6) as $i) {
            $this->attempt("person{$i}", 'wrong')->assertStatus(401);
        }

        $this->signIn($user->username)->assertStatus(429)->assertJsonStructure(['error', 'retry_after']);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7']);
        $this->signIn($user->username)->assertOk();
    }

    public function test_the_many_addresses_of_one_ipv6_connection_count_as_one(): void
    {
        config(['auth.sign_in.failures_per_address' => 3]);

        foreach (['2001:db8:0:1::1', '2001:db8:0:1::2', '2001:db8:0:1:ffff::3'] as $i => $address) {
            $this->withServerVariables(['REMOTE_ADDR' => $address])->attempt("person{$i}", 'wrong')->assertStatus(401);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:0:1::4'])->attempt('person4', 'wrong')->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:0:2::1'])->attempt('person4', 'wrong')->assertStatus(401);
    }

    public function test_signing_in_to_an_own_account_does_not_reset_the_limit_of_the_address(): void
    {
        config(['auth.sign_in.failures_per_address' => 3]);
        $own = $this->createUser();

        $this->attempt('person1', 'wrong');
        $this->attempt('person2', 'wrong');
        foreach (range(1, 4) as $i) {
            $this->signIn($own->username)->assertOk();
        }
        $this->attempt('person3', 'wrong')->assertStatus(401);

        $this->attempt('person4', 'wrong')->assertStatus(429);
    }

    public function test_the_json_sign_in_reports_that_a_second_factor_is_needed(): void
    {
        $user = $this->createUser(['two_factor_enabled' => true, 'two_factor_secret' => 'JBSWY3DPEHPK3PXP']);

        $this->signIn($user->username)->assertStatus(403)->assertJson(['two_factor_required' => true]);

        $this->assertNull($this->signedInUser());
    }

    public function test_the_sign_in_form_checks_the_captcha_when_it_is_configured(): void
    {
        config(['recaptchav3.enabled' => true, 'recaptchav3.sitekey' => 'site', 'recaptchav3.secret' => 'secret']);
        Http::fake(['*/siteverify' => Http::response(['success' => false])]);
        $user = $this->createUser();

        $this->post('/auth/login', ['login' => $user->username, 'password' => self::PASSWORD, 'g-recaptcha-response' => 'forged'])
            ->assertSessionHasErrors('captcha');

        $this->assertNull($this->signedInUser());
    }

    private function failTimes(string $login, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->attempt($login, 'Wrong-Horse-7')->assertStatus(401);
        }
    }

    private function signIn(string $login): TestResponse
    {
        return $this->attempt($login, self::PASSWORD);
    }

    private function attempt(string $login, string $password): TestResponse
    {
        $this->nextRequest();

        return $this->postJson('/api/login', ['login' => $login, 'password' => $password]);
    }

    private function signedInUser(): ?User
    {
        $this->nextRequest();

        return Auth::user();
    }
}
