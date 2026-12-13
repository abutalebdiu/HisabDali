<?php

namespace App\Modules\Profile\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Profile\Models\UserPhoto;
use App\Modules\Profile\Requests\ProfilePhotoRequest;
use App\Modules\Profile\Requests\ProfileRequest;
use App\Modules\Profile\Support\MyBusinesses;
use App\Modules\Profile\Support\Profile;
use App\Modules\Profile\Support\ProfileLocation;
use App\Modules\Profile\Support\ProfilePhotos;
use App\Modules\Profile\Support\ProfileSettings;
use App\Modules\Profile\Support\SummaryPeriod;
use App\Support\BanglaInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Added by hand: the JSON side of M01.03 and M01.04 for the app (SRS R1
 * Part 2a M01.03 §10, M01.04 §10). Same pattern as AppMenu's
 * panel.api_menu: session sign-in, answers in the SRS error shape
 * {"error": {"code": "VALIDATION_FAILED", "message", "fields"}}. These are
 * person-level ("/me"), so they live in the website's account area
 * (/account/api/...), not in the business panel, which sends a person with
 * no business away.
 *
 *   GET   /account/api/me                       account.api.me
 *   PATCH /account/api/me                       account.api.me_update
 *   POST  /account/api/me/attachments           account.api.photo   (stand-in: multipart upload, no upload URL)
 *   GET   /account/api/me/businesses            account.api.businesses
 *   GET   /account/api/me/businesses/summary    account.api.summary
 */
class ProfileApiController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        return response()->json(Profile::payload($request->user()), 200, ['Cache-Control' => 'private, no-cache']);
    }

    /** PATCH /me: only the keys sent change. location_id or photo_attachment_id null clears it. */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $input = $request->only(['name', 'locale', 'location_id', 'address_line', 'photo_attachment_id']);

        foreach (['name', 'address_line'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = BanglaInput::text($input[$field]);
            }
        }

        $check = Validator::make($input, ProfileRequest::fieldRules(true) + [
            'location_id' => ['nullable', 'uuid'],
            'photo_attachment_id' => ['nullable', 'uuid'],
        ], [], __('profile.fields'));

        $location = null;
        $photo = null;

        $check->after(function ($v) use ($input, $user, &$location, &$photo) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            if (array_key_exists('location_id', $input)) {
                $location = ProfileLocation::fromId($input['location_id'], $user);

                if ($location[2] !== null) {
                    $v->errors()->add('location_id', __($location[2]));
                }
            }

            if (! empty($input['photo_attachment_id'])) {
                $photo = UserPhoto::query()->whereKey($input['photo_attachment_id'])->where('user_id', $user->getKey())
                    ->whereIn('status', [UserPhoto::PENDING, UserPhoto::ACTIVE])->whereNull('purged_at')->first();

                if ($photo === null) {
                    $v->errors()->add('photo_attachment_id', __('profile.msg.photo_unknown'));
                }
            }
        });

        if ($check->fails()) {
            return $this->invalid($check->errors()->toArray());
        }

        $data = array_intersect_key($input, array_flip(['name', 'locale', 'address_line']));

        if ($location !== null) {
            $data['location_level'] = $location[0];
            $data['location_id'] = $location[1];
        }

        Profile::update($user, $data);

        if (array_key_exists('photo_attachment_id', $input)) {
            if ($photo !== null) {
                ProfilePhotos::use($user, $photo);
            } else {
                ProfilePhotos::remove($user);
            }
        }

        return response()->json(Profile::payload($user->refresh()) + ['message' => __('profile.msg.saved', [], $user->locale)]);
    }

    /** Stand-in for "POST /me/attachments → upload URL": the app sends the file itself (multipart "photo"). */
    public function photo(Request $request): JsonResponse
    {
        $check = Validator::make($request->all(), ProfilePhotoRequest::fieldRules(), ProfilePhotoRequest::fieldMessages(), ['photo' => __('profile.fields.photo')]);

        if ($check->fails()) {
            return $this->invalid($check->errors()->toArray());
        }

        $photo = ProfilePhotos::upload($request->user(), $request->file('photo'));

        return response()->json([
            'attachment_id' => (string) $photo->getKey(),
            'status' => $photo->status,
            'mime' => $photo->mime,
            'size_bytes' => $photo->size_bytes,
            'sha256' => $photo->sha256,
            'unused_removed_after_h' => (int) ProfileSettings::get('unused_photo_hours'),
        ], 201);
    }

    /** GET /me/businesses (FR-M01.04-01), 25 a page. */
    public function businesses(Request $request): JsonResponse
    {
        $user = $request->user();
        $page = MyBusinesses::page($user, (int) $request->query('page', 1));

        return response()->json([
            'data' => collect($page->items())->map(fn ($m) => MyBusinesses::row($m, $user))->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'has_more' => $page->hasMorePages()],
            'invites' => MyBusinesses::invites($user)->get()->map(fn ($i) => [
                'id' => (string) $i->getKey(),
                'business_name' => $i->business?->name,
                'role_name_bn' => $i->role?->name_bn,
                'role_name_en' => $i->role?->name_en ?: $i->role?->name_bn,
                'expires_at' => $i->invite_expires_at?->toIso8601String(),
            ])->values(),
        ], 200, ['Cache-Control' => 'private, no-cache']);
    }

    /** GET /me/businesses/summary (FR-M01.04-04, -05; BR-M01.04-02). Read only; no audit (§11). */
    public function summary(Request $request): JsonResponse
    {
        $period = SummaryPeriod::resolve($request->query('period'), $request->query('from'), $request->query('to'));

        if ($period['error'] !== null) {
            return $this->invalid(['period' => [__('my_businesses.period_errors.'.$period['error'], ['years' => \App\Modules\ProfitLoss\Support\ProfitSettings::get('max_years')])]]);
        }

        $user = $request->user();
        $data = MyBusinesses::summary($user, $period, (int) $request->query('page', 1));
        $d = fn (?int $p) => MyBusinesses::decimal($p);
        $fields = ['cash_bank', 'receivable', 'payable', 'income', 'expense', 'profit'];

        $rows = array_map(function (array $row) use ($d, $fields) {
            $out = [
                'id' => (string) $row['business']->getKey(),
                'name' => $row['business']->name,
                'role_key' => $row['role_key'],
                'in_owner_total' => $row['in_owner_total'],
            ];

            foreach ($fields as $f) {
                $out[$f] = $row['figures'] === null ? null : $d($row['figures'][$f]);
            }

            return $out;
        }, $data['rows']);

        $total = ['businesses' => $data['owner_total']['businesses']];
        foreach ($fields as $f) {
            $total[$f] = $d($data['owner_total'][$f]);
        }

        return response()->json([
            'period' => ['preset' => $period['preset'], 'from' => $period['from'], 'to' => $period['to']],
            'businesses' => $rows,
            'owner_total' => $total,
            'inter_business' => ['difference' => $d($data['inter_business']['difference']), 'matched' => $data['inter_business']['matched']],
            'as_of' => now('Asia/Dhaka')->toIso8601String(),
            'meta' => ['page' => $data['page'], 'total' => $data['total'], 'has_more' => $data['has_more']],
            'message' => __('my_businesses.read_only'),
        ], 200, ['Cache-Control' => 'private, no-cache']);
    }

    /** 422 in the SRS shape: the first message of each field. */
    private function invalid(array $errors): JsonResponse
    {
        return response()->json(['error' => [
            'code' => 'VALIDATION_FAILED',
            'message' => __('profile.msg.invalid'),
            'fields' => array_map(fn ($messages) => is_array($messages) ? (string) ($messages[0] ?? '') : (string) $messages, $errors),
        ]], 422);
    }
}
