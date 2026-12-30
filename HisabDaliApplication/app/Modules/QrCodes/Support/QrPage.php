<?php

namespace App\Modules\QrCodes\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Document;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\Documents\Support\DocumentSettings;
use App\Modules\Documents\Support\DocumentTypes;
use App\Modules\Lots\Models\Lot;
use App\Modules\MosquePublic\Support\PublicPage;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\Sellers\Support\Sellers;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Display;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;
use Illuminate\Database\Eloquent\Model;

/**
 * M35.02, M35.03 What the page of a code says, for the public page and for
 * the owner's live look. A fact that is switched off is not in the public
 * list at all; the live look gets every one with its switch. Added by hand
 * (batch 18).
 *
 * A row: ['key' => field, 'on' => bool, 'label' => …, 'value' => …,
 * 'url' => ?string, 'note' => ?string, 'tone' => good, bad or null].
 */
final class QrPage
{
    /**
     * Null when the page is open to everybody, else what the plain page says:
     * "replaced" for an old sticker, "closed" for everything else (switched
     * off, stopped by HisabDali, a closed business or record). Which of these
     * it is stays with the owner.
     */
    public static function why(QrCode $code): ?string
    {
        $business = Business::query()->find($code->business_id);

        return match (true) {
            $code->isStopped(), $business === null, $business->status !== 'active', ! QrCodes::moduleOn($business) => 'closed',
            ! $code->isCurrent() => 'replaced',
            ! $code->isOn(), ! QrSubjects::isOpen(QrSubjects::of($code)) => 'closed',
            default => null,
        };
    }

    /**
     * @param  bool  $all  every field with its switch, for the owner's live look
     * @return array{kind: string, title: string, rows: list<array<string, mixed>>, notes: list<string>}
     */
    public static function of(QrCode $code, bool $all = false): array
    {
        $record = QrSubjects::of($code);
        $shows = QrFields::of($code);
        $rows = $notes = [];

        if ($record instanceof Business) {
            $rows = self::business($record, $shows, $code);
        } elseif ($record instanceof Asset) {
            $rows = self::asset($record, Business::query()->findOrFail($code->business_id), $shows);
        } elseif ($record instanceof Lot) {
            [$rows, $notes] = self::lot($record, $shows, $all);
        }

        // A field with nothing to say is only seen in the live look, where it says why.
        $rows = array_values(array_filter($rows, fn (array $row) => $all || ($row['on'] && ! ($row['empty'] ?? false))));

        return ['kind' => (string) __('qr_codes.public.kinds.'.$code->kind), 'title' => QrSubjects::label($record)['name'], 'rows' => $rows, 'notes' => $notes];
    }

    /** "সাভার, ঢাকা". */
    public static function area(Business $business): string
    {
        $district = Locations::district($business->district)[app()->getLocale() === 'en' ? 'en' : 'bn'] ?? (string) $business->district;

        return implode(', ', array_filter([Upazilas::label($business->district, $business->upazila), $district]));
    }

    // ---------------------------------------------------------------- kinds

    /** @return list<array<string, mixed>> */
    private static function business(Business $business, array $shows, QrCode $code): array
    {
        $type = BusinessTypeCatalog::guide((string) $business->type);
        $profile = Sellers::for($business);
        $checked = $profile?->status === SellerProfile::APPROVED;
        $store = SellerStores::for($business);
        $store = $store !== null && $store->is_published && Sellers::canPublish($business) ? $store : null;

        return [
            self::row('kind', $shows, app()->getLocale() === 'en' ? $type['en'] ?? null : $type['bn'] ?? null),
            self::row('area', $shows, self::area($business)),
            self::row('since', $shows, Display::date($business->created_at?->copy()->timezone('Asia/Dhaka'))),
            // Always there: a page of HisabDali must not look like a check that never happened.
            ['key' => 'checked', 'on' => true, 'fixed' => true, 'label' => (string) __('qr_codes.public.checked'), 'tone' => $checked ? 'good' : null, 'url' => null, 'note' => null,
                'value' => $checked ? (string) __('qr_codes.public.checked_yes', ['date' => Display::date($profile->approved_at?->copy()->timezone('Asia/Dhaka'))]) : (string) __('qr_codes.public.checked_no')],
            self::row('shop', $shows, $store?->name, url: $store === null ? null : route('shop.store', $store->slug)),
            ...self::papers($business, $shows),
            self::row('mobile', $shows, Display::digits((string) $business->owner?->localMobile()), url: filled($business->owner?->mobile) ? 'tel:'.$business->owner->mobile : null),
            self::row('address', $shows, $business->address),
            // Batch 26 (M42.01): the price list of a salon, for the owner's live look and when it is switched on.
            ...(\App\Modules\SalonServices\Support\Services::hasPublicList($business) ? [self::row(QrFields::SALON_PRICES, $shows, \App\Modules\SalonServices\Support\Services::publicList($business))] : []),
            // Batch 30 (M48.06): the way to the published accounts of a mosque; a month only once the committee approved it.
            ...(PublicPage::offered($business) ? [self::row(QrFields::MOSQUE_ACCOUNTS, $shows, PublicPage::newest($business), url: route('qr.accounts', $code->token))] : []),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function asset(Asset $asset, Business $business, array $shows): array
    {
        $asset->loadMissing(['district', 'upazila']);
        $place = implode(', ', array_filter([$asset->upazila?->label(), $asset->district?->label()]));

        return [
            self::row('kind', $shows, $asset->typeLabel()),
            // Hired or on lease: this business uses it and does not own it, and whose it is stays unsaid.
            array_replace(self::row('owner', $shows, $business->name), $asset->isOwn() ? [] : ['label' => (string) __('qr_codes.public.used_by')]),
            self::row('area', $shows, $place !== '' ? $place : self::area($business)),
            ...self::papers($asset, $shows),
            self::row('mobile', $shows, Display::digits((string) $business->owner?->localMobile()), url: filled($business->owner?->mobile) ? 'tel:'.$business->owner->mobile : null),
        ];
    }

    /** @return array{0: list<array<string, mixed>>, 1: list<string>} */
    private static function lot(Lot $lot, array $shows, bool $all): array
    {
        // The live look follows the trail with every switch on, so that what the other business holds back can be told.
        $from = LotTrail::back($lot, $all ? array_map(fn () => true, $shows) : $shows);
        $cycle = $from->cycle();
        $harvest = $from->harvest();
        // Held: the business these goods came from does not show it, so neither may this one.
        $row = fn (string $field, ?string $value, ?string $note = null): array => $from->may[$field]
            ? self::row($field, $shows, $value, note: $note) : array_replace(self::row($field, $shows, null), ['why' => 'held']);
        $days = $from->may['pesticide'] ? $from->pesticideDays() : null;
        $farm = $from->farm();
        $agreed = $farm !== null && QrConsents::agreed((string) $farm->getKey());

        $rows = [
            ['key' => 'crop', 'on' => true, 'fixed' => true, 'label' => (string) __('qr_codes.public.crop'), 'value' => (string) $cycle?->crop?->label(), 'empty' => $cycle?->crop === null, 'url' => null, 'note' => null, 'tone' => null],
            $row('variety', $cycle?->variety?->label()),
            $row('grade', $from->grade === null ? null : (string) __('lots.options.grade.'.$from->grade)),
            $row('area', $from->stopped === null ? $from->area() : null),
            $row('harvest', $harvest === null ? null : Display::date($harvest->harvested_on)),
            $row('pesticide', $days === null ? null : (string) __($days === 0 ? 'qr_codes.public.pesticide_same_day' : 'qr_codes.public.pesticide_days', ['days' => Display::number($days)]), (string) __('qr_codes.public.pesticide_note')),
            array_replace($row('farm_name', $agreed ? $farm->name : null), $agreed || $farm === null ? [] : ['why' => 'no_consent']),
        ];

        $notes = array_values(array_filter([
            $from->splits > 0 ? (string) __('qr_codes.public.split') : null,
            $from->bought ? (string) __('qr_codes.public.bought') : null,
            $from->stopped !== null ? (string) __('qr_codes.public.stopped.'.$from->stopped) : null,
        ]));

        return [$rows, $notes];
    }

    // --------------------------------------------------------------- pieces

    /** @return array<string, mixed> */
    private static function row(string $field, array $shows, ?string $value, ?string $url = null, ?string $note = null): array
    {
        return ['key' => $field, 'on' => (bool) ($shows[$field] ?? false), 'label' => (string) __('qr_codes.public.'.$field), 'value' => (string) $value,
            'empty' => blank($value), 'url' => $url, 'note' => $note, 'tone' => null];
    }

    /**
     * One row for each kind of paper with a last day: "in time" or "ended",
     * and the day when the owner wants it. Never the paper, its number or
     * its name as typed. The newest paper of a kind counts.
     *
     * @return list<array<string, mixed>>
     */
    private static function papers(Model $owner, array $shows): array
    {
        $groups = (array) QrSettings::get('paper_groups');
        $today = DocumentSettings::today();
        $rows = [];

        $papers = Document::forOwner($owner)->withoutGlobalScope('business')
            ->where('business_id', $owner instanceof Business ? $owner->getKey() : $owner->getAttribute('business_id'))
            ->current()->where('kind', '!=', Document::PHOTO)->whereNull('page_of_id')->whereNotNull('expires_on')->orderByDesc('expires_on')->get(['id', 'kind', 'expires_on'])
            ->unique('kind')->filter(fn (Document $paper) => in_array(DocumentTypes::find($paper->kind)?->group_key, $groups, true))->take((int) QrSettings::get('papers_max'));

        foreach ($papers as $paper) {
            $good = $paper->expires_on->format('Y-m-d') >= $today;
            $rows[] = array_replace(self::row('papers', $shows, (string) __('qr_codes.public.'.($good ? 'paper_good' : 'paper_ended'))), [
                'label' => Document::kindLabel($paper->kind), 'tone' => $good ? 'good' : 'bad',
                'day' => ['on' => (bool) ($shows['papers_day'] ?? false), 'text' => (string) __('qr_codes.public.paper_day', ['date' => Display::date($paper->expires_on)])],
            ]);
        }

        if ($rows === []) {
            return [self::row('papers', $shows, null)];
        }

        // Said once, under the last one: HisabDali did not look at these papers.
        $rows[count($rows) - 1]['note'] = (string) __('qr_codes.public.paper_note');

        return $rows;
    }
}
