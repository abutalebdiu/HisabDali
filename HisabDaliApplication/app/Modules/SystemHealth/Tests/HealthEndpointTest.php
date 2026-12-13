<?php

namespace App\Modules\SystemHealth\Tests;

use App\Modules\SystemHealth\Controllers\HealthController;
use App\Modules\SystemHealth\Middleware\RequestLog;
use App\Modules\SystemHealth\Support\Heartbeat;
use App\Modules\SystemHealth\Support\RequestMetrics;
use App\Modules\SystemHealth\Support\TraceId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * M26.03 health endpoints (FR-M26.03-02/03) and the request log middleware:
 * /health/live always answers, /health/ready says ok only when the database,
 * cache and storage work and the evaluator has run recently; details only with
 * the health token; a trace id on every response. Hand-written. The two routes
 * and the middleware are wired by the lead (SHARED CHANGES), so the test adds
 * them itself when they are missing.
 */
class HealthEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'hisabdali.system_health.disks' => [],
            'hisabdali.system_health.health_token' => 'test-health-token',
            'hisabdali.system_health.request_log' => false,
        ]);

        if (! Route::has('health.live')) {
            Route::get('/health/live', [HealthController::class, 'live'])->name('health.live');
            Route::get('/health/ready', [HealthController::class, 'ready'])->name('health.ready');
        }
        Route::middleware(RequestLog::class)->get('/_test/system-health/ok', fn () => 'ok')->name('test.system_health.ok');
        Route::middleware(RequestLog::class)->get('/_test/system-health/boom', fn () => abort(500))->name('test.system_health.boom');
        app('router')->getRoutes()->refreshNameLookups();
        TraceId::reset();
    }

    public function test_live_always_answers_ok(): void
    {
        $this->getJson('/health/live')->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_ready_is_unavailable_until_the_evaluator_has_run(): void
    {
        $this->getJson('/health/ready')->assertStatus(503)->assertExactJson(['status' => 'unavailable']);

        Heartbeat::beat('evaluator');

        $this->getJson('/health/ready')->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_ready_details_need_the_health_token(): void
    {
        Heartbeat::beat('evaluator');

        $this->getJson('/health/ready', ['X-Health-Token' => 'wrong'])->assertOk()->assertJsonMissingPath('checks');

        $response = $this->getJson('/health/ready', ['X-Health-Token' => 'test-health-token']);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->assertOk()
            ->assertJsonPath('checks.database.ok', true)
            ->assertJsonPath('checks.cache.ok', true)
            ->assertJsonStructure(['status', 'checked_at', 'checks' => ['database', 'cache', 'storage', 'queue_oldest_s', 'evaluator_heartbeat_s', 'backup', 'last_jobs']]);
    }

    public function test_every_response_carries_a_trace_id_and_a_given_one_is_kept(): void
    {
        $id = $this->get('/_test/system-health/ok')->assertOk()->headers->get('X-Trace-Id');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9-]{8,40}$/', (string) $id);

        TraceId::reset();
        $this->get('/_test/system-health/ok', ['X-Trace-Id' => 'abc12345-trace'])->assertHeader('X-Trace-Id', 'abc12345-trace');

        TraceId::reset();
        $this->get('/_test/system-health/ok', ['X-Trace-Id' => 'bad id; drop table'])->assertOk();
        $this->assertNotSame('bad id; drop table', TraceId::current());
    }

    public function test_requests_and_server_errors_are_counted_per_minute(): void
    {
        $before = RequestMetrics::window(5);

        $this->get('/_test/system-health/ok');
        $this->get('/_test/system-health/ok');
        $this->get('/_test/system-health/boom');

        $after = RequestMetrics::window(5);
        $this->assertSame($before['requests'] + 3, $after['requests']);
        $this->assertSame($before['errors_5xx'] + 1, $after['errors_5xx']);
    }
}
