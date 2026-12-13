<?php

namespace App\Modules\Sync\Middleware;

use App\Modules\Sync\Models\IdempotencyKey;
use App\Modules\Sync\Support\SyncQueueSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Sync\ClientId;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * M25.03 / FR-ID-04, FR-M25.03-05, -06 One web save per form, however often
 * it is sent (double click, a resend after a slow answer). Added by hand.
 *
 * The form carries a key made when it opens — the Idempotency-Key header
 * (JSON) or the hidden field _idempotency_key from
 * @include('sync::partials.idempotency_key'). On a route:
 *
 *     Route::post('/', 'store')->middleware(IdempotentRequest::class);             // key used when sent
 *     Route::post('/', 'store')->middleware(IdempotentRequest::class.':required'); // a missing key is refused
 *
 * (an alias "idempotent" can be added in bootstrap/app.php; SHARED CHANGES).
 *
 *  - first request: the key is stored with the hash of the body; the answer
 *    (a redirect with its flash message, or a JSON body) is kept for
 *    web_key_hours (24). An answer that failed (validation errors, 4xx, 5xx)
 *    is not kept, so the person can correct the form and send it again with
 *    the same key;
 *  - the same key and body again: the kept answer (JSON: meta.replayed =
 *    true, HTTP 200; a page: the same redirect and message). Nothing runs twice;
 *  - the same key with another body: ID_CONFLICT (FR-M25.03-06);
 *  - a second click while the first is still running waits up to
 *    web_key_wait_seconds for its answer, then says "সংরক্ষণ হচ্ছে…".
 */
class IdempotentRequest
{
    public const FIELD = '_idempotency_key';

    public const HEADER = 'Idempotency-Key';

    public function handle(Request $request, Closure $next, string $mode = 'optional'): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        $key = $request->header(self::HEADER) ?? $request->input(self::FIELD);
        $key = is_string($key) ? strtolower(trim($key)) : '';

        if ($key === '') {
            return $mode === 'required' ? $this->refuse($request, 'VALIDATION_FAILED', __('sync_conflicts.errors.key_missing'), 422) : $next($request);
        }

        if (! ClientId::isValid($key)) {
            return $this->refuse($request, 'VALIDATION_FAILED', __('sync_conflicts.errors.key_invalid'), 422);
        }

        $hash = $this->hash($request);
        $row = $this->claim($user->getKey(), $key, $hash, $request);

        if ($row !== null) {
            return $this->repeat($request, $row, $hash);
        }

        $response = $next($request);

        $this->keep($user->getKey(), $key, $request, $response);

        return $response;
    }

    /** Store the key as running; returns the row of an earlier request with this key, or null when this one is first. */
    private function claim(string $userId, string $key, string $hash, Request $request): ?IdempotencyKey
    {
        IdempotencyKey::query()->where('user_id', $userId)->where('key', $key)->where('expires_at', '<=', now())->delete();

        $existing = IdempotencyKey::query()->where('user_id', $userId)->where('key', $key)->first();
        if ($existing) {
            return $existing;
        }

        try {
            $row = new IdempotencyKey;
            $row->forceFill([
                'key' => $key,
                'user_id' => $userId,
                'business_id' => CurrentBusiness::id(),
                'method' => $request->method(),
                'path' => Str::limit('/'.ltrim($request->path(), '/'), 247, ''),
                'request_hash' => $hash,
                'status_code' => null,
                'expires_at' => now()->addHours(max(1, (int) SyncQueueSettings::get('web_key_hours'))),
            ])->save();

            return null;
        } catch (UniqueConstraintViolationException) {
            return IdempotencyKey::query()->where('user_id', $userId)->where('key', $key)->first();
        }
    }

    /** The same key came again. */
    private function repeat(Request $request, IdempotencyKey $row, string $hash): Response
    {
        if (! hash_equals((string) $row->request_hash, $hash)) {
            return $this->refuse($request, 'ID_CONFLICT', __('sync_conflicts.errors.key_conflict'), 409);
        }

        // The first request is still running: wait a little for its answer.
        $until = microtime(true) + max(0, (float) SyncQueueSettings::get('web_key_wait_seconds'));
        while ($row && $row->status_code === null && microtime(true) < $until) {
            usleep(200_000);
            $row = IdempotencyKey::query()->whereKey($row->getKey())->first();
        }

        if (! $row || $row->status_code === null) {
            return $this->refuse($request, 'IN_PROGRESS', __('sync_conflicts.msg.saving'), 409);
        }

        $stored = (array) $row->response;

        if (($stored['type'] ?? null) === 'json') {
            $body = (array) ($stored['body'] ?? []);
            $body['meta'] = [...(array) ($body['meta'] ?? []), 'replayed' => true];

            return new JsonResponse($body, 200);
        }

        $redirect = new RedirectResponse((string) ($stored['location'] ?? url()->previous()), 302);
        foreach ((array) ($stored['flash'] ?? []) as $k => $v) {
            $request->session()->flash($k, $v);
        }
        $request->session()->flash('replayed', true);

        return $redirect;
    }

    /** Keep a good answer; forget the key after a failed one so the form can be sent again. */
    private function keep(string $userId, string $key, Request $request, Response $response): void
    {
        $query = IdempotencyKey::query()->where('user_id', $userId)->where('key', $key);
        $status = $response->getStatusCode();
        $failed = $status >= 400 || ($request->hasSession() && $request->session()->has('errors'));

        if ($failed) {
            $query->delete();

            return;
        }

        if ($response instanceof JsonResponse) {
            $stored = ['type' => 'json', 'body' => $response->getData(true)];
        } elseif ($response instanceof RedirectResponse) {
            $flash = [];
            if ($request->hasSession()) {
                foreach (['success', 'status', 'warning', 'info'] as $k) {
                    if ($request->session()->has($k)) {
                        $flash[$k] = $request->session()->get($k);
                    }
                }
            }
            $stored = ['type' => 'redirect', 'location' => $response->getTargetUrl(), 'flash' => $flash];
        } else {
            // A page or a file answer is not kept: the next send runs again.
            $query->delete();

            return;
        }

        $query->update(['status_code' => $status, 'response' => json_encode($stored, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
    }

    private function refuse(Request $request, string $code, string $message, int $status): Response
    {
        if ($request->expectsJson()) {
            return new JsonResponse(['error' => ['code' => $code, 'message' => $message, 'field' => self::FIELD]], $status);
        }

        return redirect()->back()->withInput()->with('error', $message);
    }

    /** SHA-256 of the method, path and normalized body (keys sorted, Bangla digits as typed are normalized by ClientId). */
    private function hash(Request $request): string
    {
        $body = $request->except(['_token', '_method', self::FIELD]);

        return ClientId::hash(['method' => $request->method(), 'path' => $request->path(), 'body' => $body]);
    }

    /** Delete keys past their time (daily). Returns rows deleted. */
    public static function purge(): int
    {
        return IdempotencyKey::query()->where('expires_at', '<', now())->delete();
    }
}
