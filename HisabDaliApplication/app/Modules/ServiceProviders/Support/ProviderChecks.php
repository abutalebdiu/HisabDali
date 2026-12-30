<?php

namespace App\Modules\ServiceProviders\Support;

use App\Modules\IdentityChecks\Support\Identity;
use App\Modules\IdentityChecks\Support\IdentityChecks;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ProviderPaper;
use App\Modules\ServiceProviders\Models\ProviderSkill;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M81.10 Who comes to somebody's home: the owner's verified mark
 * (IdentityChecks, nobody types an NID here), a photo of the face or of the
 * shop, the skill for each kind of service, police clearance (optional or
 * needed, by the admin's rule), the trade licence (optional). The only place
 * that writes service_provider_papers and service_provider_skills, and the
 * columns grace_until, photo_public and terms_* of service_providers.
 *
 *  - A provider is let in when missing() is empty. One kind of service that
 *    passed is enough; the others wait for their own check, and nobody can
 *    book them until then (ProviderGate).
 *  - Nobody decides on papers or skill of a business of their own.
 *  - A rule that becomes stricter stops nobody at once: who was let in
 *    before has grace_days to do what is needed.
 *  - Pictures and numbers go some days after the decision; that it was
 *    seen, and the date on it, stay. The photo stays while the provider does.
 *  - No number of a paper and no look of a face is ever in the audit log.
 *
 * Lock: the provider's row. Added by hand (batch 23).
 */
final class ProviderChecks
{
    // ------------------------------------------------------------- the marks

    /** @return array{identity: bool, skill: bool, police: bool, police_on: ?CarbonImmutable} */
    public static function marks(Provider $provider): array
    {
        return self::marksOf([$provider])[(string) $provider->getKey()];
    }

    /**
     * One query for a whole list. identity: the owner has the verified mark; skill: passed for this kind (no kind = for one at least);
     * police: HisabDali saw a clearance, police_on is the date that stands on it.
     *
     * @param  iterable<Provider>  $providers
     * @return array<string, array{identity: bool, skill: bool, police: bool, police_on: ?CarbonImmutable}> by provider id
     */
    public static function marksOf(iterable $providers, ?string $kindId = null): array
    {
        $ids = [];
        foreach ($providers as $p) {
            $ids[] = (string) $p->getKey();
        }

        if ($ids === []) {
            return [];
        }

        $none = ['identity' => false, 'skill' => false, 'police' => false, 'police_on' => null];

        return array_replace(array_fill_keys($ids, $none), DB::table('service_providers as p')->join('businesses as b', 'b.id', '=', 'p.business_id')->whereIn('p.id', $ids)->select('p.id')
            ->selectRaw("exists (select 1 from identity_checks c where c.user_id = b.owner_id and c.state = 'verified') as identity")
            ->selectRaw("exists (select 1 from service_provider_skills s where s.service_provider_id = p.id and s.state = 'passed'".($kindId === null ? '' : ' and s.service_category_id = ?').') as skill', $kindId === null ? [] : [$kindId])
            ->selectRaw("(select max(d.issued_on) from service_provider_papers d where d.service_provider_id = p.id and d.kind = 'police' and d.state = 'passed') as police_on")
            ->get()->mapWithKeys(fn ($r) => [(string) $r->id => ['identity' => (bool) $r->identity, 'skill' => (bool) $r->skill, 'police' => $r->police_on !== null, 'police_on' => $r->police_on === null ? null : CarbonImmutable::parse($r->police_on)]])->all());
    }

    /** Kinds of service whose skill check this provider passed. @return array<string, true> by id of the kind */
    public static function passedKinds(Provider $provider): array
    {
        return ProviderSkill::query()->where('service_provider_id', $provider->getKey())->where('state', ProviderSkill::PASSED)->pluck('service_category_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }

    // ------------------------------------------------------- what is missing

    /** What has to be there before HisabDali lets this provider in. @return list<string> of identity, photo, experience, skill, police, terms */
    public static function missing(Provider $provider): array
    {
        $passed = fn (string $kind) => ProviderPaper::query()->where('service_provider_id', $provider->getKey())->where('kind', $kind)->where('state', ProviderPaper::PASSED)->first();

        return array_keys(array_filter([
            'identity' => ServiceSettings::get('nid_needed') && ! Identity::businessVerified($provider->business),
            'photo' => $passed(self::photoKind($provider)) === null,
            'experience' => $provider->experience_years === null,
            'skill' => ServiceSettings::get('skill_needed') && ! self::kinds($provider)->contains(fn (array $k) => $k['state'] === ProviderSkill::PASSED),
            'police' => self::policeNeeded($provider) && ! self::policeGood($passed(ProviderPaper::POLICE)),
            'terms' => $provider->terms_at === null,
        ]));
    }

    /** What the provider still has to do itself before the page can be sent; the skill check is HisabDali's work, and the terms are a tick beside the button. @return list<string> of identity, photo, experience, police */
    public static function toSend(Provider $provider): array
    {
        $there = fn (string $kind) => ProviderPaper::query()->where('service_provider_id', $provider->getKey())->where('kind', $kind)->whereIn('state', [ProviderPaper::WAITING, ProviderPaper::PASSED])->orderByDesc('sent_at')->first();

        return array_keys(array_filter([
            'identity' => ServiceSettings::get('nid_needed') && IdentityChecks::open((string) $provider->business->owner_id) === null,
            'photo' => $there(self::photoKind($provider)) === null,
            'experience' => $provider->experience_years === null,
            'police' => self::policeNeeded($provider) && ! self::policeGood($there(ProviderPaper::POLICE), true),
        ]));
    }

    /** The photo this provider needs: the face of one technician, the front of a shop. */
    public static function photoKind(Provider $provider): string
    {
        return $provider->kind === 'shop' ? ProviderPaper::FRONT : ProviderPaper::FACE;
    }

    // ------------------------------------------------------ the police clearance

    /** The general rule; a kind of service may have its own (service_categories.police_required). */
    public static function policeRule(): bool
    {
        return ServiceSettings::get('police_rule') === 'required';
    }

    public static function kindNeedsPolice(ServiceCategory $kind): bool
    {
        return (bool) ($kind->police_required ?? self::policeRule());
    }

    /** Is it needed for anything this provider offers? */
    public static function policeNeeded(Provider $provider): bool
    {
        return self::offered($provider)->contains(fn (ServiceCategory $c) => self::kindNeedsPolice($c));
    }

    /** Passed (or, when asked, waiting) and not too old. */
    public static function policeGood(?ProviderPaper $paper, bool $waitingToo = false): bool
    {
        return $paper !== null && ($paper->state === ProviderPaper::PASSED || ($waitingToo && $paper->state === ProviderPaper::WAITING)) && $paper->issued_on->toDateString() >= ProviderGate::policeFrom();
    }

    /** The last day on which it counts. */
    public static function policeUntil(ProviderPaper $paper): CarbonImmutable
    {
        return CarbonImmutable::parse($paper->issued_on)->addMonthsNoOverflow((int) ProviderRules::get('police_months'));
    }

    // -------------------------------------------------------- kinds of service

    /**
     * Every kind this provider offers now, how its skill check stands and whether buyers can book it; closed says why not: waiting, failed or police.
     *
     * @return Collection<string, array{kind: ServiceCategory, state: string, skill: ?ProviderSkill, police: bool, open: bool, closed: ?string}> by id of the kind
     */
    public static function kinds(Provider $provider): Collection
    {
        $kinds = self::offered($provider);
        $skills = $kinds->isEmpty() ? collect() : ProviderSkill::query()->where('service_provider_id', $provider->getKey())->with('checker')->get()->keyBy(fn (ProviderSkill $s) => (string) $s->service_category_id);
        $needed = (bool) ServiceSettings::get('skill_needed');
        $grace = self::inGrace($provider);
        $police = $grace || ! $kinds->contains(fn (ServiceCategory $c) => self::kindNeedsPolice($c))
            || self::policeGood(ProviderPaper::query()->where('service_provider_id', $provider->getKey())->where('kind', ProviderPaper::POLICE)->where('state', ProviderPaper::PASSED)->first());

        return $kinds->mapWithKeys(function (ServiceCategory $c) use ($skills, $needed, $grace, $police) {
            $skill = $skills->get((string) $c->getKey());
            $state = $skill?->state ?? ProviderSkill::WAITING;
            $closed = match (true) {
                $needed && $state === ProviderSkill::FAILED => 'failed',
                $needed && $state !== ProviderSkill::PASSED && ! ($state === ProviderSkill::OLD && $grace) => 'waiting',
                self::kindNeedsPolice($c) && ! $police => 'police',
                default => null,
            };

            return [(string) $c->getKey() => ['kind' => $c, 'state' => $state, 'skill' => $skill, 'police' => self::kindNeedsPolice($c), 'open' => $closed === null, 'closed' => $closed]];
        });
    }

    /** Let in under easier rules, and the time to catch up is not over. */
    public static function inGrace(Provider $provider): bool
    {
        return $provider->grace_until !== null && $provider->grace_until->toDateString() >= ProviderGate::today();
    }

    /** The newest paper of each kind that says something now, and the one that passed. @return array<string, array{now: ?ProviderPaper, passed: ?ProviderPaper}> by kind */
    public static function papers(Provider $provider): array
    {
        $rows = ProviderPaper::query()->where('service_provider_id', $provider->getKey())->where('state', '!=', ProviderPaper::REPLACED)->orderByDesc('sent_at')->orderByDesc('id')->get()->groupBy('kind');

        return array_map(fn (string $kind) => ['now' => $rows->get($kind)?->first(), 'passed' => $rows->get($kind)?->firstWhere('state', ProviderPaper::PASSED)], array_combine(ProviderPaper::KINDS, ProviderPaper::KINDS));
    }

    /** The photo of this provider that passed, for whoever may see it. */
    public static function photo(Provider $provider): ?ProviderPaper
    {
        return ProviderPaper::query()->where('service_provider_id', $provider->getKey())->where('kind', self::photoKind($provider))->where('state', ProviderPaper::PASSED)->whereNotNull('file_path')->first();
    }

    // --------------------------------------------------------- the provider's side

    /**
     * A picture for HisabDali; one of the same kind that still waits goes.
     *
     * @throws ServiceProviderException wrong_photo, police_old, picture, picture_small
     */
    public static function send(Provider $provider, string $kind, UploadedFile $file, ?string $number, ?string $issuedOn, string $userId): ProviderPaper
    {
        if (in_array($kind, ProviderPaper::PHOTOS, true) && $kind !== self::photoKind($provider)) {
            throw new ServiceProviderException('wrong_photo', [], 'picture');
        }
        if ($kind === ProviderPaper::POLICE && (string) $issuedOn < ProviderGate::policeFrom()) {
            throw new ServiceProviderException('police_old', ['months' => Display::number(ProviderRules::get('police_months'))], 'issued_on');
        }

        // Drawing takes a moment; nobody waits behind a lock for it.
        $bytes = ProviderPictures::prepare($file);
        $path = null;

        try {
            return DB::transaction(function () use ($provider, $kind, $bytes, $number, $issuedOn, $userId, &$path) {
                $row = self::lock($provider);
                self::retire($row, $kind, ProviderPaper::WAITING);
                $path = ProviderPictures::put((string) $row->getKey(), $bytes);
                $paper = (new ProviderPaper)->forceFill([
                    'service_provider_id' => $row->getKey(), 'kind' => $kind, 'number' => in_array($kind, ProviderPaper::PHOTOS, true) ? null : $number, 'issued_on' => $kind === ProviderPaper::POLICE ? $issuedOn : null,
                    'file_path' => $path, 'sent_by' => $userId, 'sent_at' => now(),
                ]);
                $paper->save();
                self::note($row, 'commerce.service_provider.paper_sent', 'paper_sent', ['paper' => self::word($kind)], ['kind' => $kind]);
                // While the page is still being written nobody has to look.
                in_array($row->state, [Provider::DRAFT, Provider::REFUSED], true) || DB::afterCommit(fn () => ProviderNotices::toCheck($row));

                return $paper;
            });
        } catch (Throwable $e) {
            ProviderPictures::remove([$path]);

            throw $e;
        }
    }

    /** One technician became a shop, or the other way round: the photo of the other kind goes in some days, unless it is changed back. Under the lock of Providers::save(). */
    public static function photoKindChanged(Provider $row): void
    {
        $photos = fn () => ProviderPaper::query()->where('service_provider_id', $row->getKey())->whereIn('kind', ProviderPaper::PHOTOS)->where('state', ProviderPaper::PASSED);
        $photos()->where('kind', self::photoKind($row))->update(['purge_on' => null]);
        $photos()->where('kind', '!=', self::photoKind($row))->update(['purge_on' => self::daysOn('keep_refused_days')]);
    }

    /** A paper that still waits is taken back: picture and number go at once. */
    public static function takeBack(Provider $provider, string $kind): void
    {
        DB::transaction(function () use ($provider, $kind) {
            $row = self::lock($provider);

            if (self::retire($row, $kind, ProviderPaper::WAITING) > 0) {
                self::note($row, 'commerce.service_provider.paper_back', 'paper_back', ['paper' => self::word($kind)], ['kind' => $kind]);
            }
        });
    }

    /** Whether everybody sees the photo, or only a buyer whose booking was confirmed. */
    public static function photoPublic(Provider $provider, bool $public): void
    {
        DB::transaction(function () use ($provider, $public) {
            $row = self::lock($provider);

            if ($row->photo_public !== $public) {
                $row->forceFill(['photo_public' => $public])->save();
                self::note($row, 'commerce.service_provider.photo_public', $public ? 'photo_public' : 'photo_hidden', changes: ['photo_public' => [! $public, $public]]);
            }
        });
    }

    /** The owner agrees to the terms of providers as they stand today (/services/provider-terms). @throws ServiceProviderException terms_owner */
    public static function agree(Provider $provider, string $userId): void
    {
        DB::transaction(function () use ($provider, $userId) {
            $row = self::lock($provider);
            $version = (string) ProviderRules::get('terms_version');

            if ((string) $row->business?->owner_id !== $userId) {
                throw new ServiceProviderException('terms_owner', [], 'terms');
            }
            if ($row->terms_version !== $version) {
                $changes = ['terms_version' => [$row->terms_version, $version]];
                $row->forceFill(['terms_version' => $version, 'terms_at' => now(), 'terms_by' => $userId])->save();
                self::note($row, 'commerce.service_provider.terms', 'terms', changes: $changes);
            }
        });
    }

    /** The owner agreed to the text that stands there now. */
    public static function agreed(Provider $provider): bool
    {
        return $provider->terms_at !== null && $provider->terms_version === (string) ProviderRules::get('terms_version');
    }

    // ------------------------------------------------------- the admin's side

    /** @throws ServiceProviderException own_business, paper_state, police_old */
    public static function pass(ProviderPaper $paper, string $adminId): void
    {
        self::decide($paper, $adminId, function (Provider $row, ProviderPaper $p) use ($adminId) {
            if ($p->kind === ProviderPaper::POLICE && $p->issued_on->toDateString() < ProviderGate::policeFrom()) {
                throw new ServiceProviderException('police_old', ['months' => Display::number(ProviderRules::get('police_months'))]);
            }

            self::retire($row, $p->kind, ProviderPaper::PASSED);
            $keep = in_array($p->kind, ProviderPaper::PHOTOS, true) ? null : self::daysOn('keep_paper_days');
            $p->forceFill(['state' => ProviderPaper::PASSED, 'reason' => null, 'note' => null, 'decided_by' => $adminId, 'decided_at' => now(), 'purge_on' => $keep])->save();
            self::note($row, 'admin.service_provider.paper_passed', 'paper_passed', ['paper' => self::word($p->kind)], ['kind' => $p->kind]);
        });
    }

    /** @param string $reason one of ProviderPaper::REASONS; $note is read by the provider @throws ServiceProviderException own_business, paper_state */
    public static function refuse(ProviderPaper $paper, string $reason, ?string $note, string $adminId): void
    {
        self::decide($paper, $adminId, function (Provider $row, ProviderPaper $p) use ($reason, $note, $adminId) {
            $p->forceFill(['state' => ProviderPaper::REFUSED, 'reason' => $reason, 'note' => $note, 'decided_by' => $adminId, 'decided_at' => now(), 'purge_on' => self::daysOn('keep_refused_days')])->save();
            self::note($row, 'admin.service_provider.paper_refused', 'paper_refused', ['paper' => self::word($p->kind)], ['kind' => $p->kind, 'reason' => $reason]);
            DB::afterCommit(fn () => ProviderNotices::checks($row, 'paper_refused', fn (string $locale) => ['paper' => self::word($p->kind, $locale), 'why' => trim(__('service_provider_checks.reasons.'.$reason, [], $locale).' '.$note)]));
        });
    }

    /** What came of the skill check of one kind; a second one takes the place of the first. @throws ServiceProviderException own_business, kind_not_offered, skill_note */
    public static function skill(Provider $provider, string $kindId, bool $passed, string $how, ?string $note, string $adminId): ProviderSkill
    {
        return DB::transaction(function () use ($provider, $kindId, $passed, $how, $note, $adminId) {
            $row = self::lock($provider);

            if (Providers::isOwn($row, $adminId)) {
                throw new ServiceProviderException('own_business');
            }

            $kind = self::offered($row)->first(fn (ServiceCategory $c) => (string) $c->getKey() === $kindId) ?? throw new ServiceProviderException('kind_not_offered');

            if (! $passed && blank($note)) {
                throw new ServiceProviderException('skill_note', [], 'note');
            }

            $skill = ProviderSkill::query()->where('service_provider_id', $row->getKey())->where('service_category_id', $kindId)->first() ?? (new ProviderSkill)->forceFill(['service_provider_id' => $row->getKey(), 'service_category_id' => $kindId]);
            $was = $skill->state;
            $skill->forceFill(['state' => $passed ? ProviderSkill::PASSED : ProviderSkill::FAILED, 'how' => $how, 'note' => $note, 'checked_by' => $adminId, 'checked_at' => now()])->save();
            $what = $passed ? 'skill_passed' : 'skill_failed';
            self::note($row, 'admin.service_provider.'.$what, $what, ['kind' => $kind->label('bn')], array_filter(['how' => $how, 'reason' => $note]), [$kind->label('bn') => [$was, $skill->state]]);
            // Before it is let in, a yes is only one step of many.
            (! $passed || $row->isActive()) && DB::afterCommit(fn () => ProviderNotices::checks($row, $what, fn (string $locale) => ['kind' => $kind->label($locale), 'why' => (string) $note]));

            return $skill;
        });
    }

    /** More time, or less, for one that was let in before. @throws ServiceProviderException own_business */
    public static function grace(Provider $provider, string $day, string $adminId): void
    {
        DB::transaction(function () use ($provider, $day, $adminId) {
            $row = self::lock($provider);

            if (Providers::isOwn($row, $adminId)) {
                throw new ServiceProviderException('own_business');
            }

            $was = $row->grace_until?->toDateString();
            $row->forceFill(['grace_until' => $day, 'grace_told_at' => null])->save();
            self::note($row, 'admin.service_provider.grace', 'grace', changes: ['grace_until' => [$was, $day]]);
        });
    }

    /** Those let in who have something for an admin to look at: a paper that waits, a kind nobody checked. Applications stand in their own list. */
    public static function toCheck(): Builder
    {
        return Provider::query()->whereIn('service_providers.state', [Provider::ACTIVE, Provider::PAUSED])->where(function (Builder $q) {
            $q->whereExists(fn ($p) => $p->selectRaw('1')->from('service_provider_papers as cp')->whereColumn('cp.service_provider_id', 'service_providers.id')->where('cp.state', ProviderPaper::WAITING));

            if (ServiceSettings::get('skill_needed')) {
                $q->orWhereExists(fn ($o) => $o->selectRaw('1')->from('service_offers as co')->join('service_items as ci', 'ci.id', '=', 'co.service_item_id')->whereColumn('co.service_provider_id', 'service_providers.id')->where('co.is_on', true)
                    ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('service_provider_skills as cs')->whereColumn('cs.service_provider_id', 'co.service_provider_id')->whereColumn('cs.service_category_id', 'ci.service_category_id')->whereIn('cs.state', [ProviderSkill::PASSED, ProviderSkill::FAILED])));
            }
        });
    }

    /** For the board of the admins (M81.15). */
    public static function waitingCount(): int
    {
        return self::toCheck()->count();
    }

    // ------------------------------------------------- when a rule gets stricter

    /** The admin saved the rules (ServiceSettings::save): nobody who was let in is switched off at once. @param array<string, mixed> $old @param array<string, mixed> $new */
    public static function tightened(array $old, array $new): void
    {
        if (empty($old['nid_needed']) && ! empty($new['nid_needed'])) {
            self::giveTime(Provider::query()->whereDoesntHave('business', fn (Builder $b) => $b->whereExists(Identity::verifiedQuery('businesses.owner_id'))));
        }

        if (empty($old['skill_needed']) && ! empty($new['skill_needed'])) {
            $rows = DB::table('service_offers as o')->join('service_items as i', 'i.id', '=', 'o.service_item_id')->join('service_providers as p', 'p.id', '=', 'o.service_provider_id')
                ->whereIn('p.state', [Provider::ACTIVE, Provider::PAUSED])->where('o.is_on', true)
                ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('service_provider_skills as s')->whereColumn('s.service_provider_id', 'p.id')->whereColumn('s.service_category_id', 'i.service_category_id'))
                ->distinct()->get(['p.id as provider', 'i.service_category_id as kind']);

            foreach ($rows->chunk(500) as $some) {
                DB::table('service_provider_skills')->insertOrIgnore($some->map(fn ($r) => ['id' => (string) Str::uuid7(), 'service_provider_id' => $r->provider, 'service_category_id' => $r->kind, 'state' => ProviderSkill::OLD, 'created_at' => now(), 'updated_at' => now()])->values()->all());
            }

            self::giveTime(Provider::query()->whereExists(fn ($s) => $s->selectRaw('1')->from('service_provider_skills as gs')->whereColumn('gs.service_provider_id', 'service_providers.id')->where('gs.state', ProviderSkill::OLD)));
        }

        if (($old['police_rule'] ?? 'optional') !== 'required' && ($new['police_rule'] ?? 'optional') === 'required') {
            self::policeTime(ServiceCategory::query()->whereNull('police_required')->pluck('id')->all());
        }
    }

    /** A kind of service needs a police clearance from now on (ServiceCategory, when it was saved). */
    public static function kindTightened(ServiceCategory $kind, ?bool $was): void
    {
        self::kindNeedsPolice($kind) && ! ($was ?? self::policeRule()) && self::policeTime([$kind->getKey()]);
    }

    /** @param list<string> $kindIds */
    private static function policeTime(array $kindIds): void
    {
        self::giveTime(Provider::query()->whereHas('offers', fn (Builder $o) => $o->where('is_on', true)->whereHas('item', fn (Builder $i) => $i->whereIn('service_category_id', $kindIds)))
            ->whereNotExists(fn ($d) => $d->selectRaw('1')->from('service_provider_papers as gd')->whereColumn('gd.service_provider_id', 'service_providers.id')->where('gd.kind', ProviderPaper::POLICE)->where('gd.state', ProviderPaper::PASSED)->where('gd.issued_on', '>=', ProviderGate::policeFrom())));
    }

    private static function giveTime(Builder $who): void
    {
        $until = self::daysOn('grace_days');
        $who->whereIn('service_providers.state', [Provider::ACTIVE, Provider::PAUSED])->where(fn (Builder $q) => $q->whereNull('service_providers.grace_until')->orWhere('service_providers.grace_until', '<', $until))
            ->update(['grace_until' => $until, 'grace_told_at' => null, 'updated_at' => now()]);
    }

    // ---------------------------------------------------------- every night

    /** Pictures whose day has come go; who needs a newer clearance, or whose time to catch up ends, is told once. @return array{cleaned: int, asked: int, told: int} */
    public static function run(): array
    {
        $out = ['cleaned' => 0, 'asked' => 0, 'told' => 0];
        $today = ProviderGate::today();
        $most = (int) ProviderRules::get('batch');

        foreach (ProviderPaper::query()->whereNotNull('purge_on')->where('purge_on', '<=', $today)->whereNotIn('service_provider_id', \App\Modules\DataRetention\Support\Holds::held(DB::table('service_providers'), 'service_bookings', 'business_id')->select('id'))->orderBy('purge_on')->limit($most)->get() as $paper) {
            DB::transaction(function () use ($paper, $today, &$out) {
                $row = self::lock($paper->provider);
                $p = ProviderPaper::query()->whereKey($paper->getKey())->lockForUpdate()->first();

                if ($p?->purge_on !== null && $p->purge_on->toDateString() <= $today) {
                    // A photo without its picture is none.
                    in_array($p->kind, ProviderPaper::PHOTOS, true) && $p->state === ProviderPaper::PASSED && $p->forceFill(['state' => ProviderPaper::REPLACED]);
                    self::wipe($p);
                    self::note($row, 'commerce.service_provider.paper_cleaned', 'paper_cleaned', ['paper' => self::word($p->kind)], ['kind' => $p->kind], actor: 'system');
                    $out['cleaned']++;
                }
            });
        }

        $soon = CarbonImmutable::parse(ProviderGate::policeFrom())->addDays((int) ProviderRules::get('police_ask_days'))->toDateString();
        $papers = ProviderPaper::query()->where('kind', ProviderPaper::POLICE)->where('state', ProviderPaper::PASSED)->whereNull('asked_at')->where('issued_on', '<', $soon)
            ->whereHas('provider', fn (Builder $q) => $q->where('state', Provider::ACTIVE))->with('provider.business')->orderBy('issued_on')->limit($most)->get();

        foreach ($papers as $paper) {
            $needed = self::policeNeeded($paper->provider);

            // Where nobody needs one it is only told once it is a year old.
            if (! $needed && self::policeGood($paper)) {
                continue;
            }

            $paper->forceFill(['asked_at' => now()])->save();
            ProviderNotices::checks($paper->provider, $needed ? 'police_needed' : 'police_old', fn () => ['date' => (string) Display::date(self::policeUntil($paper))]);
            $out['asked']++;
        }

        $near = Provider::query()->where('state', Provider::ACTIVE)->whereNull('grace_told_at')->whereBetween('grace_until', [$today, CarbonImmutable::parse($today)->addDays((int) ProviderRules::get('grace_tell_days'))->toDateString()])->with('business')->orderBy('grace_until')->limit($most)->get();

        foreach ($near as $provider) {
            $provider->forceFill(['grace_told_at' => now()])->save();

            if (self::stops($provider) !== []) {
                ProviderNotices::checks($provider, 'grace_ends', fn () => ['date' => (string) Display::date($provider->grace_until)]);
                $out['told']++;
            }
        }

        return $out;
    }

    /** What closes the page or a kind of service once the time to catch up is over (or now, when there is none). @return list<string> of identity, skill, police */
    public static function stops(Provider $provider): array
    {
        $after = (clone $provider)->forceFill(['grace_until' => null]);
        $kinds = self::kinds($after);

        return array_keys(array_filter([
            'identity' => ServiceSettings::get('nid_needed') && ! Identity::businessVerified($provider->business),
            'skill' => $kinds->contains(fn (array $k) => in_array($k['closed'], ['waiting', 'failed'], true)),
            'police' => self::policeNeeded($provider) && ! self::policeGood(self::papers($provider)[ProviderPaper::POLICE]['passed']),
        ]));
    }

    /** Pictures, numbers, notes and skills of a provider whose owner's account is deleted. Inside AccountDeletion's transaction. */
    public static function forget(Provider $row): void
    {
        foreach (ProviderPaper::query()->where('service_provider_id', $row->getKey())->lockForUpdate()->get() as $paper) {
            self::wipe($paper);
            $paper->delete();
        }

        ProviderSkill::query()->where('service_provider_id', $row->getKey())->delete();
        $row->forceFill(['photo_public' => false, 'grace_until' => null, 'terms_by' => null]);
    }

    // -------------------------------------------------------------- inside

    /** Kinds with a service that is on in its list, in the order of the catalogue. @return Collection<int, ServiceCategory> */
    private static function offered(Provider $provider): Collection
    {
        return ServiceCategory::query()->whereHas('items', fn (Builder $i) => $i->whereIn('service_items.id', DB::table('service_offers')->where('service_provider_id', $provider->getKey())->where('is_on', true)->select('service_item_id')))->orderBy('position')->orderBy('name_en')->get();
    }

    /** @param Closure(Provider, ProviderPaper): mixed $do */
    private static function decide(ProviderPaper $paper, string $adminId, Closure $do): void
    {
        DB::transaction(function () use ($paper, $adminId, $do) {
            $row = self::lock($paper->provider);
            $p = ProviderPaper::query()->whereKey($paper->getKey())->lockForUpdate()->firstOrFail();

            if (Providers::isOwn($row, $adminId)) {
                throw new ServiceProviderException('own_business');
            }
            if ($p->state !== ProviderPaper::WAITING) {
                throw new ServiceProviderException('paper_state');
            }

            $do($row, $p);
        });
    }

    /** What stands in this state makes room for a newer one, and its picture goes. */
    private static function retire(Provider $row, string $kind, string $state): int
    {
        $papers = ProviderPaper::query()->where('service_provider_id', $row->getKey())->where('kind', $kind)->where('state', $state)->get();

        foreach ($papers as $paper) {
            $paper->forceFill(['state' => ProviderPaper::REPLACED]);
            self::wipe($paper);
        }

        return $papers->count();
    }

    /** Picture and number go; that it was there, and the date on it, stay. The file goes once the step is kept. */
    private static function wipe(ProviderPaper $paper): void
    {
        $path = $paper->file_path;
        $paper->forceFill(['file_path' => null, 'number' => null, 'purge_on' => null])->save();
        DB::afterCommit(fn () => ProviderPictures::remove([$path]));
    }

    private static function lock(Provider $provider): Provider
    {
        return Provider::query()->whereKey($provider->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function daysOn(string $key): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->addDays((int) ProviderRules::get($key))->toDateString();
    }

    private static function word(string $kind, string $locale = 'bn'): string
    {
        return (string) __('service_provider_checks.papers.'.$kind, [], $locale);
    }

    /** @param array<string, string> $words @param array<string, string> $meta @param array<string, array{0: mixed, 1: mixed}> $changes */
    private static function note(Provider $row, string $event, string $key, array $words = [], array $meta = [], array $changes = [], ?string $actor = null): void
    {
        Audit::record($event, $row, summary: __('service_provider_checks.audit.'.$key, ['number' => $row->number] + $words, 'bn'), changes: $changes, meta: $meta, business: (string) $row->business_id, actorType: $actor);
    }
}
