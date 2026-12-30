<?php

namespace App\Modules\LaunchReview\Tests;

use App\Modules\LaunchReview\Support\LaunchChecks;
use App\Modules\LaunchReview\Support\Proxies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\EncryptedStore;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** M26.05 Whose word is taken for the address of a visitor, and what was typed is encrypted while it waits in the session. Added by hand (batch 51). */
class ProxiesAndSessionsTest extends TestCase
{
    use RefreshDatabase;

    private function check(string $key): bool
    {
        return (bool) collect(LaunchChecks::all())->firstWhere('key', $key)['ok'];
    }

    private function seenAs(string $trusted, string $from = '10.0.0.5'): string
    {
        config(['hisabdali.launch_review.trusted_proxies' => $trusted]);
        Proxies::register();

        return (string) $this->withServerVariables(['REMOTE_ADDR' => $from])->get('/_who', ['X-Forwarded-For' => '103.4.5.6'])->getContent();
    }

    public function test_only_a_named_proxy_is_believed(): void
    {
        Route::get('/_who', fn () => request()->ip().' '.(Proxies::unknown() ?? 'known'));

        $this->assertSame('10.0.0.5 10.0.0.5', $this->seenAs(''));
        $this->assertSame('103.4.5.6 known', $this->seenAs('10.0.0.5'));
        $this->assertSame('103.4.5.6 known', $this->seenAs(' 192.168.1.1 , 10.0.0.0/24'));
        $this->assertSame('8.8.4.4 8.8.4.4', $this->seenAs('10.0.0.0/24', '8.8.4.4'));
        $this->assertSame('103.4.5.6 known', $this->seenAs('*'));
        // A slip of the pen trusts nobody.
        $this->assertSame('10.0.0.5 10.0.0.5', $this->seenAs('10.0.0, abc, 10.0.0.0/99'));
        // Without the header nobody stands in between.
        config(['hisabdali.launch_review.trusted_proxies' => '']);
        Proxies::register();
        $this->assertSame('10.0.0.5 known', $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->get('/_who')->getContent());
    }

    public function test_the_review_tells_of_a_proxy_that_is_not_named_and_of_open_sessions(): void
    {
        $this->assertTrue($this->check('sessions'));
        $this->assertTrue($this->check('proxies'));
        config(['session.encrypt' => false]);
        $this->assertFalse($this->check('sessions'));

        Route::get('/_who', fn () => (string) Proxies::unknown());
        $this->seenAs('');
        $this->app->forgetInstance('request');
        $this->assertFalse(collect(LaunchChecks::all())->firstWhere('key', 'proxies')['ok']);
        foreach (['bn', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach (['sessions', 'proxies'] as $key) {
                foreach (['title', 'bad', 'fix'] as $part) {
                    $words = LaunchChecks::words(['key' => $key, 'values' => ['list' => ['10.0.0.5']]], $part);
                    $this->assertStringNotContainsString('launch_review.', $words);
                }
            }
            $this->assertStringContainsString('10.0.0.5', LaunchChecks::words(['key' => 'proxies', 'values' => ['list' => ['10.0.0.5']]], 'bad'));
        }
    }

    public function test_an_open_session_of_before_is_simply_empty_and_nothing_breaks(): void
    {
        $this->assertStringContainsString("env('SESSION_ENCRYPT', true)", (string) file_get_contents(config_path('session.php')));
        $handler = new ArraySessionHandler(120);
        $id = str_repeat('a', 40);
        $handler->write($id, serialize(['login_web' => 7, '_old_input' => ['words' => 'ডায়াবেটিস']]));

        $store = new EncryptedStore('s', $handler, app('encrypter'), $id);
        $store->start();
        $this->assertNull($store->get('login_web'));
        $store->put('_old_input', ['words' => 'ডায়াবেটিস']);
        $store->save();
        $this->assertStringNotContainsString('ডায়াবেটিস', $handler->read($id));
        $again = new EncryptedStore('s', $handler, app('encrypter'), $id);
        $again->start();
        $this->assertSame('ডায়াবেটিস', $again->get('_old_input')['words']);
    }
}
