<?php

namespace Tests\Feature;

use App\Support\OddQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * No page breaks on an address with a list where it reads one word
 * (App\Support\OddQuery): every plain page of the admin, of a farm's panel,
 * of the website and of the account is opened that way. Added by hand (batch 50).
 */
class OddQueryTest extends TestCase
{
    use RefreshDatabase;

    /** The usual names of filters, all as lists, one of them deep. */
    private const ODD = 'q[x]=1&status[]=a&page[]=2&sort[a]=b&type[]=a&kind[]=a&from[]=2026-01-01&to[]=2026-01-02&month[]=2026-01&day[]=1&year[]=2026&date[]=1&tab[]=a&category[]=a&district[]=a&upazila[]=a&union[]=a&party[a][b]=1&item[]=a&business[]=a&mobile[]=1&search[]=a&group[]=a&per_page[]=5';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    public function test_the_admin_pages(): void
    {
        $this->signInAdmin();
        $this->open(fn (string $uri) => str_starts_with($uri, 'admin'));
    }

    public function test_the_panel(): void
    {
        $this->signInOwner('farm');
        $this->open(fn (string $uri) => str_starts_with($uri, 'panel') && ! preg_match('#^panel/(mosque|school|coaching|tutor|club|coop|flat|chamber|diag|hotel|rest|event|garage|vet|press|travel|con_|bus_|mess|rent|salon|laundry|tailor|brick|factory|furniture|fish|hatchery|dairy|fat_|poultry|mill|cold)#', $uri));
    }

    public function test_the_website_the_account_and_the_look_ups(): void
    {
        $here = fn (string $uri) => preg_match('#^(panel|admin|_|storage|sanctum|up$)#', $uri) !== 1;
        $this->open($here);
        $this->signInOwner('retail');
        $this->open($here);
    }

    public function test_the_visitor_gets_the_page_with_the_rest_of_the_address(): void
    {
        $this->signInAdmin();
        Route::get('/odd-page', fn () => 'word: '.trim((string) request()->query('q')).' ticks: '.implode(',', (array) request()->query('ticks')))->middleware('web');
        $this->get('/odd-page?q[x]=1&city='.rawurlencode('ঢাকা').'&n=2')->assertRedirect(url('/odd-page').'?'.http_build_query(['city' => 'ঢাকা', 'n' => 2]));
        $this->followingRedirects()->get('/odd-page?q[x]=1')->assertOk()->assertSee('word:');
        // A page that reads a list keeps it, and a list deeper than it knows is no error either.
        $this->get('/odd-page?ticks[]=a&ticks[]=b')->assertOk()->assertSee('ticks: a,b');
        $this->followingRedirects()->get('/odd-page?ticks[a][b]=c')->assertOk();
    }

    public function test_other_faults_and_other_answers_stay_as_they_are(): void
    {
        Route::get('/odd-fault', fn () => throw new RuntimeException('a real fault'))->middleware('web');
        Route::get('/odd-none', fn () => abort(404))->middleware('web');
        Route::post('/odd-post', fn () => (string) request()->query('q'))->middleware('web');
        $this->get('/odd-fault')->assertStatus(500);
        $this->get('/odd-none?q[]=1')->assertNotFound();
        $this->post('/odd-post?q[]=1')->assertStatus(500);
        $this->assertFalse(OddQuery::isItsFault(new RuntimeException('Array to string conversion')), 'nothing is hidden where the address has no list');

        // The fault log: silent about the made-up address, not about a real fault.
        Route::get('/odd-word', fn () => (string) request()->query('q'))->middleware('web');
        $log = Log::spy();
        $this->get('/odd-word?q[]=1')->assertRedirect(url('/odd-word'));
        $log->shouldNotHaveReceived('error');
        $this->get('/odd-fault?q[]=1')->assertRedirect(url('/odd-fault'));
        $log->shouldHaveReceived('error')->once();
    }

    /** A tick-box filter that breaks is our own fault: neither the log nor the person who ticked it is told that all is well. */
    public function test_a_fault_behind_a_filter_of_our_own_is_not_hidden(): void
    {
        Route::get('/odd-ticks', fn () => trim(request()->query('ticks')))->middleware('web');
        $log = Log::spy();
        $this->from(url('/odd-ticks'))->get('/odd-ticks?ticks[]=a')->assertStatus(500);
        $log->shouldHaveReceived('error')->once();
        // Another site, and a name that only begins like ours, are not our page.
        $this->from('https://example.org/x')->get('/odd-ticks?ticks[]=a')->assertRedirect(url('/odd-ticks'));
        $this->from(rtrim(url('/'), '/').'.example.org/x')->get('/odd-ticks?ticks[]=a')->assertRedirect(url('/odd-ticks'));
        $log->shouldHaveReceived('error')->once();
    }

    /** A program that asked for some gets a refusal, never the answer to another question. */
    public function test_a_program_is_told_that_its_question_was_wrong(): void
    {
        Route::get('/odd-word', fn () => (string) request()->query('q'))->middleware('web');
        Route::get('/odd-fault', fn () => throw new RuntimeException('a real fault'))->middleware('web');
        $this->getJson('/odd-word?q[]=1')->assertStatus(400)->assertExactJson(['message' => 'Bad Request']);
        $this->getJson('/odd-fault?q[]=1')->assertStatus(500);
    }

    /** The ages of dues are a real tick-box filter. */
    public function test_a_real_filter_with_tick_boxes_still_works(): void
    {
        $this->signInOwner('farm');
        $bucket = \App\Modules\Parties\Support\DuesAge::BUCKETS[0];
        $html = (string) $this->get(route('panel.parties.dues_age', ['bucket' => [$bucket]]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/value="'.preg_quote($bucket, '/').'"[^>]*checked/', $html);
        $this->followingRedirects()->get(route('panel.parties.dues_age').'?bucket[a][b]=1')->assertOk();
    }

    /** @param callable(string): bool $wanted */
    private function open(callable $wanted): void
    {
        $broken = [];
        $n = $mended = 0;

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || $route->parameterNames() !== [] || ! $wanted($route->uri())) {
                continue;
            }

            $n++;
            $level = DB::transactionLevel();
            DB::beginTransaction();
            $response = $this->get('/'.ltrim($route->uri(), '/').'?'.self::ODD);

            $mended += (int) ($response->headers->get('Location') === url($route->uri()));

            if ($response->getStatusCode() >= 500 && $response->getStatusCode() !== 503) {
                $broken[] = ($route->getName() ?? $route->uri()).': '.mb_substr((string) $response->exception?->getMessage(), 0, 200);
            }

            while (DB::transactionLevel() > $level) {
                DB::rollBack();
            }
        }

        $this->assertGreaterThan(20, $n);
        $this->assertGreaterThan(2, $mended, 'pages that would have broken');
        $this->assertSame([], $broken);
    }
}
