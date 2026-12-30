<?php

namespace App\Modules\Licences\Support;

use App\Models\Business;
use App\Models\Document;
use App\Modules\Documents\Support\DocumentOwners;
use App\Modules\Documents\Support\DocumentSettings;
use App\Modules\Documents\Support\DocumentTypes;
use App\Modules\Documents\Support\LicencePapers;
use App\Modules\Documents\Support\Renewals;
use App\Modules\Hatchery\Support\HatchSettings;
use App\Modules\MillRuns\Support\MillKinds;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M60.05, M61.05, M72.05 (batch 43) and M83.05 (batch 46): the papers a feed shop, a rice mill, a cold storage, a brick kiln or a pharmacy
 * usually has, each with the paper of the business itself out of Documents
 * (M34). No store of its own: adding, renewing and reminding are those of
 * Documents. Which papers there are is config('hisabdali.licences.papers');
 * what the shop said it does not need is businesses.settings "licences".
 * Nothing is blocked here and nobody is told that something is broken.
 * Added by hand (batch 37).
 */
final class LicenceList
{
    public const KEY = 'licences';

    private const DEFAULTS = [
        // Papers by what the business does; the order is the order of the page.
        'papers' => [
            'feed' => ['drug_license', 'feed_license', 'trade_license'],
            'mill' => ['agri_market_license', 'food_grain_license', 'trade_license', 'fire_license', 'boiler_certificate', 'environment_clearance'],
            'storage' => ['agri_market_license', 'trade_license', 'fire_license', 'environment_clearance'],
            'kiln' => ['kiln_license', 'environment_clearance', 'trade_license', 'fire_license'],
            'clinic' => ['drug_license', 'trade_license'], // batch 45 (M78): only while it sells medicine; "I do not need it" puts it away
            'pharmacy' => ['drug_license', 'trade_license'], // batch 46 (M83.05)
            'hatchery' => ['fish_hatchery_registration'], // batch 47 (M85.05): only while he has a hatchery
            'fish_farm' => ['fish_farm_registration'], // batch 47 (M85)
        ],
        // How many days before the end renewal may be asked for, where a source says it.
        'renew_from_days' => ['drug_license' => 90],
        // How many days before the end renewal has to be asked for at the latest, where a source says it.
        'renew_by_days' => ['kiln_license' => 30, 'fish_hatchery_registration' => 30],
        // What a source says (lang licences.law.<paper>.<part>): shown for these only.
        'law' => ['drug_license' => ['feed', 'clinic', 'pharmacy'], 'feed_license' => ['feed'], 'agri_market_license' => ['mill', 'storage'], 'kiln_license' => ['kiln'], 'environment_clearance' => ['kiln'], 'fish_hatchery_registration' => ['hatchery'], 'fish_farm_registration' => ['fish_farm']],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.licences.'.$key, self::DEFAULTS[$key]);
    }

    /** What the business does that needs papers: feed, mill, storage, kiln, clinic (batch 45), pharmacy (batch 46), hatchery and fish_farm (batch 47). @return list<string> */
    public static function parts(Business $business): array
    {
        return [...(ModuleSwitch::on($business, 'M60') ? ['feed'] : []), ...(ModuleSwitch::on($business, 'M61') ? MillKinds::of($business) : []), ...(ModuleSwitch::on($business, 'M72') ? ['kiln'] : []), ...(ModuleSwitch::on($business, 'M78') ? ['clinic'] : []), ...(ModuleSwitch::on($business, 'M83') ? ['pharmacy'] : []), ...(HatchSettings::has($business) ? ['hatchery'] : []), ...(ModuleSwitch::on($business, 'M85') ? ['fish_farm'] : [])];
    }

    /** @return list<string> kinds of paper, each once */
    public static function kinds(Business $business): array
    {
        $papers = (array) self::get('papers');

        return array_values(array_unique(array_merge(...array_map(fn (string $p) => array_values((array) ($papers[$p] ?? [])), self::parts($business)), ...[[]])));
    }

    /** @return list<string> */
    public static function notNeeded(Business $business): array
    {
        return array_values(array_filter((array) data_get($business->settings, self::KEY.'.not_needed', []), is_string(...)));
    }

    public static function need(Business $business, string $kind, bool $needed): void
    {
        $label = DocumentTypes::label($kind, 'bn');

        DB::transaction(function () use ($business, $kind, $needed, $label) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $settings = is_array($row->settings) ? $row->settings : [];
            $list = array_values(array_diff(self::notNeeded($row), [$kind]));
            $settings[self::KEY] = ['not_needed' => $needed ? $list : [...$list, $kind]] + (array) ($settings[self::KEY] ?? []);
            $row->forceFill(['settings' => $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            Audit::record('core.document.licence.'.($needed ? 'needed' : 'not_needed'), $business, summary: (string) __('licences.audit.'.($needed ? 'needed' : 'not_needed'), ['paper' => $label], 'bn'), business: $business);
        });
    }

    /**
     * Each paper of the list with what is known of it. state: ok, soon,
     * ended, no_date, missing or not_needed.
     *
     * @return list<array{kind: string, label: string, paper: ?Document, state: string, left: ?int, renew_from: ?string, renew_by: ?string, renew: bool, law: list<string>}>
     */
    public static function rows(Business $business, ?string $today = null): array
    {
        $today ??= DocumentSettings::today();
        $kinds = self::kinds($business);
        // The newest end first; one without a day only when there is no other.
        $papers = $kinds === [] ? collect() : Document::query()->withoutGlobalScope('business')->where('documents.business_id', $business->getKey())->where('documentable_type', Document::ownerTypeOf($business))->where('documentable_id', (string) $business->getKey())
            ->current()->whereNull('page_of_id')->whereIn('kind', $kinds)->orderByRaw('expires_on IS NULL')->orderByDesc('expires_on')->orderByDesc('created_at')->get()->unique('kind')->keyBy('kind');
        $elsewhere = $papers->isEmpty() ? [] : LicencePapers::among($papers->map(fn (Document $d) => (string) $d->getKey())->values()->all(), $business);
        $not = self::notNeeded($business);
        $parts = self::parts($business);
        $out = [];

        foreach ($kinds as $kind) {
            /** @var Document|null $paper */
            $paper = $papers->get($kind);
            $left = $paper?->expires_on === null ? null : (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($paper->expires_on->toDateString()), false);
            $from = self::get('renew_from_days')[$kind] ?? null;
            $by = self::get('renew_by_days')[$kind] ?? null;
            $out[] = [
                'kind' => $kind, 'label' => DocumentTypes::label($kind), 'paper' => $paper, 'left' => $left,
                'state' => match (true) {
                    in_array($kind, $not, true) => 'not_needed',
                    $paper === null => 'missing',
                    $left === null => 'no_date',
                    $left < 0 => 'ended',
                    $left <= (int) DocumentSettings::get('soon_days') => 'soon',
                    default => 'ok',
                },
                'renew_from' => $from === null || $left === null ? null : CarbonImmutable::parse($paper->expires_on->toDateString())->subDays((int) $from)->toDateString(),
                'renew_by' => $by === null || $left === null || $left < (int) $by ? null : CarbonImmutable::parse($paper->expires_on->toDateString())->subDays((int) $by)->toDateString(),
                // A licence of the online shop is renewed there (M15.02).
                'renew' => $paper !== null && Renewals::canRenew($paper) && ! in_array((string) $paper->getKey(), $elsewhere, true),
                'law' => array_values(array_intersect((array) (self::get('law')[$kind] ?? []), $parts)),
            ];
        }

        return $out;
    }

    /** What the dashboard says a word about: ended or not there. @return list<array<string, mixed>> */
    public static function open(Business $business): array
    {
        return array_values(array_filter(self::rows($business), fn (array $r) => in_array($r['state'], ['ended', 'missing'], true)));
    }

    public static function maySee(Business $business): bool
    {
        return DocumentOwners::canView($business);
    }
}
