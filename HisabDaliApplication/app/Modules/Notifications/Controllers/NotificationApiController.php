<?php

namespace App\Modules\Notifications\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AccountSecurity\Support\Devices;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Requests\NotificationPreferenceRequest;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Notifications\Support\NotifySettings;
use App\Modules\Notifications\Support\Preferences;
use App\Support\Audit\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * M22.02 / M22.03 JSON twins of the app's endpoints (SRS §10), on the
 * panel session until the app's token API exists (stand-in, like the Help
 * module's /panel/api/*). Added by hand.
 *
 *   GET  /panel/api/notifications?business_id=&unread=1&cursor=&limit=30   GET /me/notifications
 *   GET  /panel/api/notifications/{id}          GET /me/notifications/{id} (also marks delivered)
 *   POST /panel/api/notifications/{id}/read     POST /me/notifications/{id}/read → 204
 *   POST /panel/api/notifications/read-all      POST /me/notifications/read-all {business_id, before}
 *   GET|PUT /panel/api/notification-preferences GET|PUT /me/notification-preferences
 *   PUT  /panel/api/devices/current/push-token  PUT /me/devices/current/push-token → 204
 *
 * Errors: VALIDATION_FAILED (422, the field named), NOT_FOUND (404).
 * The cursor is the created_at|id of the last item (newest first).
 */
class NotificationApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $unread = $request->query('unread');

        if ($unread !== null && ! in_array($unread, ['0', '1', 'true', 'false'], true)) {
            return $this->invalid('unread');
        }

        $business = $request->query('business_id');
        if ($business !== null && $business !== '' && (! Str::isUuid($business) || ! $user->activeMemberships()->where('business_id', $business)->exists())) {
            return $this->invalid('business_id');
        }

        $max = (int) NotifySettings::get('api_max_limit');
        $limit = max(1, min($max, (int) ($request->query('limit') ?: NotifySettings::get('api_limit'))));
        [$cursorAt, $cursorId] = $this->cursor($request->query('cursor'));

        $items = Notification::query()->visibleTo($user)->with('business:id,name')
            ->when($business, fn ($q) => $q->where('business_id', $business))
            ->when(in_array($unread, ['1', 'true'], true), fn ($q) => $q->unread())
            ->when($cursorAt !== null, fn ($q) => $q->where(fn ($w) => $w->where('created_at', '<', $cursorAt)
                ->orWhere(fn ($s) => $s->where('created_at', $cursorAt)->where('id', '<', $cursorId))))
            ->orderByDesc('created_at')->orderByDesc('id')->limit($limit + 1)->get();

        $more = $items->count() > $limit;
        $items = $items->take($limit);
        $last = $items->last();

        return response()->json([
            'items' => $items->map(fn (Notification $n) => $this->item($n))->values(),
            'next_cursor' => $more && $last ? base64_encode($last->created_at->format('Y-m-d\TH:i:s.uP').'|'.$last->id) : null,
            'unread_count' => Notify::unreadCount($user),
        ]);
    }

    public function show(Request $request, string $notification): JsonResponse
    {
        $item = $this->find($request, $notification);
        if ($item === null) {
            return $this->notFound();
        }

        Notify::markDelivered($item);

        return response()->json($this->item($item->refresh()->load('business:id,name')));
    }

    public function read(Request $request, string $notification): Response|JsonResponse
    {
        $item = $this->find($request, $notification);
        if ($item === null) {
            return $this->notFound();
        }

        Notify::markRead($request->user(), $item);

        return response()->noContent();
    }

    public function readAll(Request $request): JsonResponse
    {
        $business = $request->input('business_id');
        if ($business !== null && $business !== '' && ! Str::isUuid((string) $business)) {
            return $this->invalid('business_id');
        }

        $before = now();
        if ($request->filled('before')) {
            try {
                $before = min(now(), Carbon::parse((string) $request->input('before')));
            } catch (\Throwable) {
                return $this->invalid('before');
            }
        }

        return response()->json(['marked' => Notify::markAllRead($request->user(), $business ?: null, $before)]);
    }

    public function preferences(Request $request): JsonResponse
    {
        return response()->json(Preferences::matrix($request->user()));
    }

    public function updatePreferences(NotificationPreferenceRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            Preferences::save($request->user(), $data['business_id'], $data['groups']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => 'VALIDATION_FAILED', 'message' => $e->getMessage()], 422);
        }

        return response()->json(Preferences::matrix($request->user()));
    }

    /** FR-M22.02-08: the app sends a new token whenever FCM gives one. Audited without the token value. */
    public function pushToken(Request $request): Response|JsonResponse
    {
        $token = $request->input('push_token');
        if (! is_string($token) || $token === '' || strlen($token) > 4096) {
            return $this->invalid('push_token');
        }

        $device = Devices::current($request);
        if ($device === null) {
            return $this->notFound();
        }

        $device->forceFill(['push_token' => $token])->save();
        Audit::record('core.notification.push_token.updated', $device, null, [], ['device_code' => $device->device_code], false, $request->user());

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function item(Notification $n): array
    {
        return [
            'id' => (string) $n->id,
            'ntf_id' => $n->ntf_id,
            'business_id' => $n->business_id ? (string) $n->business_id : null,
            'business_name' => $n->business?->name,
            'pinned' => (bool) $n->pinned,
            'title' => $n->title,
            'body' => $n->body,
            'route' => $n->safeUrl(),
            'created_at' => $n->created_at?->copy()->timezone((string) NotifySettings::get('timezone'))->toIso8601String(),
            'read_at' => $n->read_at?->copy()->timezone((string) NotifySettings::get('timezone'))->toIso8601String(),
        ];
    }

    private function find(Request $request, string $id): ?Notification
    {
        return Str::isUuid($id) ? Notification::query()->visibleTo($request->user())->whereKey($id)->first() : null;
    }

    /** @return array{0: ?Carbon, 1: ?string} */
    private function cursor(mixed $cursor): array
    {
        if (! is_string($cursor) || $cursor === '') {
            return [null, null];
        }

        $parts = explode('|', (string) base64_decode($cursor, true), 2);

        if (count($parts) !== 2 || ! Str::isUuid($parts[1])) {
            return [null, null];
        }

        try {
            return [Carbon::parse($parts[0]), $parts[1]];
        } catch (\Throwable) {
            return [null, null];
        }
    }

    private function invalid(string $field): JsonResponse
    {
        return response()->json(['error' => 'VALIDATION_FAILED', 'field' => $field, 'message' => __('notifications.msg.invalid_field', ['field' => $field])], 422);
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['error' => 'NOT_FOUND'], 404);
    }
}
