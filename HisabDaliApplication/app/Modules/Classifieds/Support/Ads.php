<?php

namespace App\Modules\Classifieds\Support;

use App\Models\User;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\AdBoosts\Support\AdBoosts;
use App\Modules\Addresses\Support\Addresses;
use App\Modules\AdPackages\Support\AdPackages;
use App\Modules\AdReview\Support\AdReports;
use App\Modules\AdReview\Support\AdReviews;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Models\AdModel;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Privacy\Support\Age;
use App\Modules\SafeDeals\Support\SafeDealAds;
use App\Modules\Storefront\Support\KnownUnion;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\Site\UnionPick;
use App\Support\Site\Upazilas;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * M80.02 Personal ads: the only place that writes ads (their pictures:
 * AdPhotos). One is always somebody's own: mine() is the only way to it for
 * the poster, and a draft is seen by nobody else, not even an admin.
 *
 *     start() → a draft → save() as often as wanted → send() → "review"
 *
 * send() asks AdCheck for everything again and looks whether a free place is
 * left (Plan 07 §8); without one the ad stays a draft. What was sent is
 * changed by change(): it is a draft again, off the public pages, keeps its
 * place, and goes to review anew. What an admin decides, and taking one down,
 * is App\Modules\AdReview\Support\AdReviews (M80.07). Added by hand (batch 19).
 */
final class Ads
{
    /** What the poster may still change or end. */
    public const CHANGEABLE = [Ad::REVIEW, Ad::FIX, Ad::LIVE, Ad::EXPIRED, Ad::CLOSED];

    public const CLOSABLE = [Ad::REVIEW, Ad::FIX, Ad::LIVE, Ad::EXPIRED];

    /** This person's own ad, or 404. */
    public static function mine(User $user, string $id): Ad
    {
        return Ad::query()->where('user_id', $user->getKey())->with(['category.parent', 'brand', 'brandModel', 'business'])->findOrFail($id);
    }

    /** Why this person cannot post now (lang classifieds.errors.*), or null. */
    public static function whyNot(User $user): ?string
    {
        return match (true) {
            ! AdSettings::get('open') => 'closed',
            // The account keeps no birth date, only whether somebody is under 18 (M26.04).
            Age::why($user) !== null => Age::why($user),
            AdSanction::banOf((string) $user->getKey()) !== null => 'banned',
            default => null,
        };
    }

    /** @throws AdException closed, minor, age, drafts */
    public static function start(User $user, string $title, ?AdCategory $category): Ad
    {
        return DB::transaction(function () use ($user, $title, $category) {
            self::mayPost($user);
            self::lockPerson($user);
            $most = (int) AdSettings::get('max_drafts');

            if (Ad::query()->where('user_id', $user->getKey())->where('state', Ad::DRAFT)->count() >= $most) {
                throw new AdException('drafts', ['max' => Display::number($most)], 'title');
            }

            $ad = new Ad;
            $ad->forceFill([
                'user_id' => $user->getKey(), 'title' => $title, 'ad_category_id' => $category?->getKey(),
                'price_type' => $category === null ? 'total' : AdTree::priceTypes($category)[0],
                'contact_name' => mb_substr((string) $user->name, 0, 100), 'contact_mobile' => Mobile::normalize($user->mobile), 'touched_at' => now(),
            ] + self::place($user))->save();

            return $ad->refresh();
        });
    }

    /**
     * Keeps what the poster wrote so far; only what is in $data changes.
     *
     * @param  array<string, mixed>  $data  columns of ads; price_paisa in paisa; price_type '' = the category's first; details key => value
     */
    public static function save(Ad $ad, array $data): Ad
    {
        return DB::transaction(function () use ($ad, $data) {
            $row = self::draft($ad);
            $model = array_key_exists('ad_model_id', $data) && $data['ad_model_id'] !== null ? AdModel::query()->find($data['ad_model_id']) : null;

            if ($model !== null) {
                // The model says which brand it is, whatever was picked beside it.
                $data['ad_brand_id'] = $model->ad_brand_id;
                $data['details'] = self::specs($row, $model, $data);
            }

            $row->forceFill($data);
            // A union of another upazila is one that was not picked again (batch 50).
            $row->union_name = UnionPick::read($row->district, $row->upazila, $row->union_name);
            $row->ad_brand_id === null || $row->brand_name = null;
            $row->ad_model_id === null || $row->model_name = null;

            // Only chat: no number is kept, so none can be shown.
            if ($row->contact_mode === 'chat') {
                $row->forceFill(['contact_mobile' => null, 'proved_mobile' => null, 'whatsapp' => false]);
            }

            self::keepWhatFits($row);
            self::touch($row);

            return $row->refresh();
        });
    }

    /** M80.17 (batch 48): "is it still there?" is answered by itself, or not; whatever state the ad is in. */
    public static function autoThere(Ad $ad, bool $on): void
    {
        DB::transaction(fn () => Ad::query()->whereKey($ad->getKey())->lockForUpdate()->firstOrFail()->forceFill(['auto_there' => $on])->save());
    }

    /** The number of the ad passed its own code (Otp "ad_contact"). */
    public static function prove(Ad $ad, string $mobile): Ad
    {
        return DB::transaction(function () use ($ad, $mobile) {
            $row = self::draft($ad);

            if (Mobile::normalize($row->contact_mobile) === Mobile::normalize($mobile)) {
                $row->proved_mobile = Mobile::normalize($mobile);
                self::touch($row);
            }

            return $row->refresh();
        });
    }

    /**
     * The poster looked at it, agrees to the rules and sends it: an admin looks at it before anybody else.
     *
     * @throws AdException closed, minor, unfinished, limit
     */
    public static function send(Ad $ad, User $user): Ad
    {
        return DB::transaction(function () use ($ad, $user) {
            self::mayPost($user);
            // One at a time: the free places are counted, and pictures of two ads sent at once must find each other.
            DB::select("SELECT pg_advisory_xact_lock(hashtext('ads.send'))");
            $row = self::draft($ad);

            if (AdCheck::problems($row, $user) !== []) {
                throw new AdException('unfinished');
            }

            $group = AdTree::group($row->category);
            $days = (int) AdSettings::get('limit_days');
            $hasPlace = $row->counted_at !== null && $row->counted_group === $group && $row->counted_at->gt(now()->subDays($days));
            // One more ad was paid for (M80.10): that place belongs to this ad.
            $extra = AdBoosts::hasExtra($row);
            // M80.12: an ad of a business with a package stands on a place of the package first.
            $hasPlace = AdPackages::place($row, $hasPlace, $extra);

            if (! $hasPlace && ! $extra && $row->package_order_id === null && self::left($user, $group, $row) === 0) {
                throw new AdException('limit', ['count' => Display::number((int) AdSettings::free($group)), 'days' => Display::number($days), 'group' => (string) __('ad_categories.options.limit_group.'.$group)]);
            }

            $again = $row->submitted_at !== null;
            $row->number ??= self::nextNumber();
            $row->forceFill([
                'slug' => $row->slug ?? self::slug($row), 'state' => Ad::REVIEW, 'reviewed_at' => null, 'reason_key' => null, 'submitted_at' => now(), 'counted_at' => $hasPlace ? $row->counted_at : now(), 'counted_group' => $group,
                'rules_version' => (int) AdSettings::get('rules_version'), 'rules_agreed_at' => now(), 'closed_at' => null,
                'check_word' => ($word = AdText::toCheck(AdCheck::words($row))) === null ? null : mb_substr($word, 0, 100),
            ]);
            self::touch($row);
            AdPhotos::match($row);
            $extra && AdBoosts::useExtra($row);
            self::audit($row, $again ? 'sent_again' : 'sent');
            // What the server finds in it; one of a known person may be live at once (M80.07).
            AdReviews::sent($row);

            return $row->refresh();
        });
    }

    /** What was sent becomes a draft again; it keeps its free place unless it was closed, and its days and place in the list: changing one is no way to the top (batch 20). */
    public static function change(Ad $ad): Ad
    {
        return self::move($ad, self::CHANGEABLE, function (Ad $row) {
            // M80.18 (batch 48): not while a safe deal has it.
            SafeDealAds::isTaken((string) $row->getKey()) && throw new AdException('reserved');
            // One that was closed gave its place away.
            $gone = $row->state === Ad::CLOSED ? ['counted_at' => null, 'counted_group' => null, 'closed_at' => null] : [];
            $row->forceFill($gone + ['state' => Ad::DRAFT, 'live_at' => null, 'sold_at' => null, 'sold_paisa' => null]);
            self::touch($row);
            self::audit($row, 'changing');
        });
    }

    public static function close(Ad $ad): Ad
    {
        return self::move($ad, self::CLOSABLE, function (Ad $row) {
            // M80.18 (batch 48): not while a safe deal has it.
            SafeDealAds::isTaken((string) $row->getKey()) && throw new AdException('reserved');
            $row->forceFill(['state' => Ad::CLOSED, 'closed_at' => now()]);
            self::touch($row);
            self::audit($row, 'closed');
        });
    }

    public static function delete(Ad $ad): void
    {
        DB::transaction(function () use ($ad) {
            $row = self::draft($ad);
            AdPhotos::forget([(string) $row->getKey()]);
            $row->submitted_at === null || self::audit($row, 'deleted');
            $row->delete();
        });
    }

    /** Free places this person has left in a group; null while they are not counted. @param Ad|null $but not counted itself */
    public static function left(User $user, string $group, ?Ad $but = null): ?int
    {
        $free = AdSettings::free($group);

        if ($free === null) {
            return null;
        }

        // Closing or selling one gives its place back (Plan 07 §8); one taken down by an admin does not.
        $used = Ad::query()->where('user_id', $user->getKey())->where('counted_group', $group)->where('counted_at', '>', now()->subDays((int) AdSettings::get('limit_days')))
            ->whereNotIn('state', [Ad::CLOSED, Ad::SOLD])
            // Nor one with a place that was paid for.
            ->whereNotExists(AdBoosts::withoutExtra())
            // Nor one on a place of a package (M80.12).
            ->whereNull('ads.package_order_id')->when($but !== null, fn ($q) => $q->whereKeyNot($but->getKey()))->count();

        return max(0, $free - $used);
    }

    /** M01.05: nothing of the person's ads stays when the account goes. */
    public static function forget(string $userId): void
    {
        $ids = Ad::query()->where('user_id', $userId)->pluck('id')->map(strval(...))->all();
        AdPhotos::forget($ids);
        // M80.08: what they reported, what was reported about them, penalties.
        AdReports::forget($userId);
        Ad::query()->whereIn('id', $ids)->delete();
    }

    /** The nightly job: drafts nobody touched for draft_days go with their pictures. One that fails never stops the others. */
    public static function run(): int
    {
        $done = 0;
        $before = now()->subDays((int) AdSettings::get('draft_days'));

        foreach (\App\Support\Privacy\Retention::free(Ad::query(), 'account', 'business_id', ['user_id'])->where('state', Ad::DRAFT)->where('touched_at', '<', $before)->orderBy('touched_at')->limit((int) AdSettings::get('batch'))->pluck('id') as $id) {
            try {
                $done += DB::transaction(function () use ($id, $before) {
                    $row = Ad::query()->where('state', Ad::DRAFT)->where('touched_at', '<', $before)->whereKey($id)->lockForUpdate()->first();

                    if ($row === null) {
                        return 0;
                    }

                    AdPhotos::forget([(string) $row->getKey()]);
                    $row->delete();

                    return 1;
                });
            } catch (Throwable $e) {
                Log::warning('ads.job failed', ['ad' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }

    /** The row, locked, while it is still a draft. Inside a transaction. @throws AdException not_draft */
    public static function draft(Ad $ad): Ad
    {
        $row = Ad::query()->whereKey($ad->getKey())->lockForUpdate()->with(['category.parent', 'user'])->firstOrFail();

        if (! $row->isDraft()) {
            throw new AdException('not_draft');
        }

        return $row;
    }

    public static function touch(Ad $ad): void
    {
        $ad->forceFill(['touched_at' => now()])->save();
    }

    // -------------------------------------------------------------- inside

    private static function mayPost(User $user): void
    {
        if (($why = self::whyNot($user)) !== null) {
            throw new AdException($why);
        }
    }

    /** @param list<string> $from */
    private static function move(Ad $ad, array $from, Closure $do): Ad
    {
        return DB::transaction(function () use ($ad, $from, $do) {
            $row = Ad::query()->whereKey($ad->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($row->state, $from, true)) {
                throw new AdException('moved_on');
            }

            $do($row);

            return $row->refresh();
        });
    }

    /** What does not belong to the category any more goes: a condition, a price kind, brand, model, other fields. */
    private static function keepWhatFits(Ad $row): void
    {
        $row->unsetRelation('category');
        $category = $row->category()->with(['parent.conditionSet', 'conditionSet'])->first();

        if ($category === null) {
            $row->price_type = $row->price_type ?: 'total';

            return;
        }

        $row->condition = isset(AdTree::conditions($category)[$row->condition]) ? $row->condition : null;
        $types = AdTree::priceTypes($category);
        $row->price_type = in_array($row->price_type, $types, true) ? $row->price_type : $types[0];
        $brands = AdTree::brands($category, $row->ad_brand_id, $row->ad_model_id);
        $brand = $brands->first(fn ($b) => $b->getKey() === $row->ad_brand_id);
        $row->ad_brand_id = $brand?->getKey();
        $row->ad_model_id = $brand?->models->contains(fn ($m) => $m->getKey() === $row->ad_model_id) ? $row->ad_model_id : null;

        if ($brands->isEmpty()) {
            $row->forceFill(['brand_name' => null, 'model_name' => null]);
        }

        $keys = AdTree::fields($category, all: true)->pluck('key')->all();
        $row->details = array_filter(array_intersect_key((array) $row->details, array_flip($keys)), fn ($v) => $v !== null && $v !== '');
    }

    /**
     * What is known of the model goes into the fields the poster left empty, and in place of what the model before had put there.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function specs(Ad $row, AdModel $model, array $data): array
    {
        $details = (array) ($data['details'] ?? $row->details);

        if ((string) $row->ad_model_id === (string) $model->getKey()) {
            return $details;
        }

        $before = (array) ($row->ad_model_id === null ? [] : AdModel::query()->find($row->ad_model_id)?->specs);

        foreach ((array) $model->specs + $before as $key => $ignored) {
            $typed = (string) ($details[$key] ?? '');

            if ($typed === '' || (isset($before[$key]) && $typed === (string) $before[$key])) {
                $details[$key] = $model->specs[$key] ?? null;
            }
        }

        return $details;
    }

    /** Asked once: the place of the last ad, else of the account, else the default address; the union when it is known (KnownUnion). @return array<string, ?string> */
    private static function place(User $user): array
    {
        $last = Ad::query()->where('user_id', $user->getKey())->whereNotNull('upazila')->orderByDesc('touched_at')->first(['district', 'upazila', 'union_name', 'area']);

        if ($last !== null) {
            return ['district' => $last->district, 'upazila' => $last->upazila, 'union_name' => UnionPick::read($last->district, $last->upazila, $last->union_name), 'area' => $last->area];
        }

        $address = Upazilas::valid($user->district, $user->upazila) ? ['district' => $user->district, 'upazila' => $user->upazila] : (Addresses::of($user)[0] ?? []);

        return Upazilas::valid($address['district'] ?? null, $address['upazila'] ?? null) ? ['district' => $address['district'], 'upazila' => $address['upazila'], 'union_name' => KnownUnion::ofPerson($user, $address['district'], $address['upazila'])] : [];
    }

    private static function lockPerson(User $user): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['ads.person.'.$user->getKey()]);
    }

    private static function audit(Ad $row, string $what): void
    {
        Audit::record('market.ad.'.$what, $row, summary: __('classifieds.audit.'.$what, ['number' => $row->number], 'bn'), meta: ['state' => $row->state], business: false);
    }

    /** "walton-252-ad-26-000001": the English letters and numbers of the title, then the number of the ad; it never changes. */
    private static function slug(Ad $row): string
    {
        return ltrim(rtrim(mb_substr(Str::slug((string) preg_replace('/[^\x20-\x7E]+/', ' ', (string) BanglaInput::digits((string) $row->title))), 0, 60), '-').'-'.mb_strtolower((string) $row->number), '-');
    }

    /** AD-26-000001. */
    private static function nextNumber(): string
    {
        $stem = AdSettings::get('number_prefix').'-'.Carbon::now('Asia/Dhaka')->format('y').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('ads.number'))");
        $last = DB::table('ads')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), (int) AdSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
