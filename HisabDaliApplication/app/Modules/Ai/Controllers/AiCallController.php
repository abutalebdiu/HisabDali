<?php

namespace App\Modules\Ai\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Modules\Ai\Models\AiCall;
use App\Modules\Ai\Support\AiGateway;
use App\Modules\Ai\Support\AiSettings;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M36.01 AI call log (admin, PG-D18 "কল"). Added by hand: the ai_calls
 * rows newest first with filters (business name, feature, status, error,
 * prompt key, provider, from and to dates in Asia/Dhaka) and one call's
 * details. Only masked text exists to be shown (FR-M36.01-07); after
 * ai.log_days it is cleared and only the hash and counts remain.
 */
class AiCallController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $calls = $this->filtered($filters)
            ->with(['business:id,name', 'user:id,name'])
            ->orderByDesc('created_at')
            ->paginate((int) AiSettings::get('per_page'))
            ->withQueryString();

        return view('ai::ai_calls.index', [
            'calls' => $calls,
            'filters' => $filters,
            'features' => array_keys((array) AiSettings::get('features')),
            'errorCodes' => array_keys(AiGateway::ERRORS),
        ]);
    }

    public function show(AiCall $aiCall): View
    {
        $aiCall->load(['business:id,name', 'user:id,name', 'prompt']);

        return view('ai::ai_calls.show', [
            'call' => $aiCall,
            'history' => AuditLog::query()->where('subject_id', (string) $aiCall->getKey())->orderBy('created_at')->get(),
        ]);
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        $code = fn ($v) => is_string($v) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', $v) ? $v : null;

        return [
            'q' => trim((string) $request->query('q', '')),
            'feature' => $code($request->query('feature')),
            'status' => in_array($request->query('status'), AiCall::STATUSES, true) ? $request->query('status') : null,
            'error' => array_key_exists((string) $request->query('error'), AiGateway::ERRORS) ? $request->query('error') : null,
            'prompt' => $code($request->query('prompt')),
            'provider' => array_key_exists((string) $request->query('provider'), AiGateway::PROVIDERS) ? $request->query('provider') : null,
            'from' => $date($request->query('from')),
            'to' => $date($request->query('to')),
        ];
    }

    private function filtered(array $f): Builder
    {
        $tz = (string) AiSettings::get('timezone');
        $like = '%'.addcslashes(mb_strtolower($f['q']), '%_\\').'%';

        return AiCall::query()
            ->when($f['q'] !== '', fn ($q) => $q->whereHas('business', fn ($b) => $b->whereRaw('lower(name) like ?', [$like])))
            ->when($f['feature'], fn ($q) => $q->where('feature', $f['feature']))
            ->when($f['status'], fn ($q) => $q->where('status', $f['status']))
            ->when($f['error'], fn ($q) => $q->where('error', $f['error']))
            ->when($f['prompt'], fn ($q) => $q->where('prompt_key', $f['prompt']))
            ->when($f['provider'], fn ($q) => $q->where('provider', $f['provider']))
            ->when($f['from'], fn ($q) => $q->where('created_at', '>=', Carbon::parse($f['from'], $tz)->startOfDay()->utc()))
            ->when($f['to'], fn ($q) => $q->where('created_at', '<=', Carbon::parse($f['to'], $tz)->endOfDay()->utc()));
    }
}
