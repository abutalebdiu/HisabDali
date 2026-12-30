<?php

namespace App\Modules\ServicePlans\Support;

use App\Models\Membership;
use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\ServiceBookings\Support\AnswerTime;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Support\Areas;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceOffices\Support\OfficeRequests;
use App\Modules\ServiceOffices\Support\OfficeRules;
use App\Modules\ServicePlans\Models\ContractUnit;
use App\Modules\ServicePlans\Models\ContractVisit;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Modules\ServicePlans\Models\ServicePlan;
use App\Support\Audit\Audit;
use App\Support\Display;
use App\Support\Site\Upazilas;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M81.16 Yearly contracts: asked for by the buyer, confirmed by the provider,
 * ended by time or early by one of the two, and renewed. The states stand at
 * ServiceContract; visits are ContractVisits', money is ContractMoney's.
 *
 * - The contract is between the buyer and the provider. HisabDali is no
 *   party of it, takes no commission and no fee, and holds no money.
 * - The price is worked out again when it is asked for and must be what the
 *   page showed; then it is locked with all terms.
 * - Nobody pays before the provider said yes.
 * - Ended early: what was paid for visits that were not done is worked out and
 *   shown to both. The provider writes how much goes back; when it is less
 *   than that, the buyer has to say yes first.
 *
 * Locks: the person (advisory), the contract, then what bookings and the
 * books lock. Notices go after the transaction. Added by hand (batch 48).
 */
final class Contracts
{
    /**
     * The buyer asks for a contract; the same form_key again gives the first one back.
     *
     * @param  array{units: list<string>, district: string, upazila: string, address: string, wish_month: string, seen: int, form_key: string, words?: ?string, renewed_from?: ?ServiceContract, office_place?: ?string}  $data  seen = the whole price in paisa the page showed; wish_month = a day in it
     * @param  ServiceOffice|null  $office  the contract is for an office (ServiceOffices) of which the buyer is a person who may ask, and approve such a sum; office_place is the place of it
     *
     * @throws ContractException
     */
    public static function ask(User $buyer, ServicePlan $plan, array $data, ?ServiceOffice $office = null): ServiceContract
    {
        return DB::transaction(function () use ($buyer, $plan, $data, $office) {
            Bookings::lockPerson((string) $buyer->getKey());
            $have = ServiceContract::query()->where('form_key', $data['form_key'])->first();

            if ($have !== null) {
                return (string) $have->user_id === (string) $buyer->getKey() ? $have : throw new ContractException('again');
            }

            self::mayAsk($buyer);
            $plan = Plans::find((string) $plan->getKey()) ?? throw new ContractException('plan_gone');
            $provider = $plan->provider;
            $units = array_values(array_filter(array_map(fn ($u) => trim((string) $u), $data['units']), fn (string $u) => $u !== ''));
            $count = count($units);
            $month = CarbonImmutable::parse($data['wish_month'])->startOfMonth();
            $now = CarbonImmutable::now('Asia/Dhaka')->startOfMonth();
            $from = $data['renewed_from'] ?? null;

            if ($office !== null) {
                // Locked: it cannot be closed in this very moment (Offices::close, batch 51).
                $office = OfficeRules::lock((string) $office->getKey());
                $person = OfficeRules::person((string) $buyer->getKey(), (string) $office->getKey());
                $office->isActive() && $person?->may('ask') || throw new ContractException('office_right');
                // A contract is no request that can wait inside the office: who needs somebody's yes lets that person ask.
                OfficeRequests::needs($person, $office, (int) $data['seen']) && throw new ContractException('office_approval');
            }
            if ($from !== null) {
                ServiceContract::query()->whereKey($from->getKey())->lockForUpdate()->first();
                self::mayRenew($from->refresh()) || throw new ContractException('renewed');
            }
            if ($count < 1 || $count > ContractRules::get('units_max')) {
                throw new ContractException('units', ['most' => Display::number(ContractRules::get('units_max'))], 'units');
            }
            if ($month->format('Y-m') < $now->format('Y-m') || $month->format('Y-m') > $now->addMonths(ContractRules::get('months_ahead') - 1)->format('Y-m')) {
                throw new ContractException('month', field: 'wish_month');
            }
            if (Membership::withoutGlobalScope('business')->where('business_id', $plan->business_id)->where('user_id', $buyer->getKey())->where('status', Membership::ACTIVE)->exists()) {
                throw new ContractException('own');
            }
            if (! Areas::isOpen($data['district'], $data['upazila'], $plan->item) || ! $provider->areas->contains(fn ($a) => $a->district === $data['district'] && ($a->upazila === null || Upazilas::current($a->district, $a->upazila) === Upazilas::current($data['district'], $data['upazila'])))) {
                throw new ContractException('area', field: 'district');
            }

            $unit = $plan->unitPaisa($count);

            if ($unit * $count !== (int) $data['seen']) {
                throw new ContractException('moved', ['price' => Money::show($unit * $count)], 'units');
            }

            $contract = (new ServiceContract)->forceFill([
                'number' => self::number(), 'user_id' => $buyer->getKey(), 'business_id' => $plan->business_id, 'service_provider_id' => $provider->getKey(), 'provider_name' => $provider->name, 'service_plan_id' => $plan->getKey(),
                'service_item_id' => $plan->service_item_id, 'service_option_id' => $plan->service_option_id, 'service_name' => $plan->item->names(), 'option_name' => $plan->option?->names(),
                'service_office_id' => $office?->getKey(), 'service_office_place_id' => $office === null ? null : ($data['office_place'] ?? null), 'renewed_from_id' => $from?->getKey(), 'state' => ServiceContract::ASKED, 'terms' => self::terms($plan), 'units_count' => $count, 'unit_paisa' => $unit, 'price_paisa' => $unit * $count,
                'buyer_name' => mb_substr((string) ($office?->name ?? $buyer->name), 0, 100), 'district' => $data['district'], 'upazila' => $data['upazila'], 'address' => $data['address'], 'wish_month' => $month->toDateString(), 'words' => blank($data['words'] ?? null) ? null : $data['words'],
                'answer_by' => AnswerTime::by(now(), (int) ServiceSettings::get('confirm_minutes'), now()->addYear()), 'form_key' => $data['form_key'],
            ]);
            $contract->save();

            foreach ($units as $i => $name) {
                (new ContractUnit)->forceFill(['service_contract_id' => $contract->getKey(), 'name' => mb_substr($name, 0, 120), 'sort' => $i])->save();
            }

            DB::afterCommit(fn () => ContractNotices::provider($contract, $from === null ? 'asked' : 'asked_again'));

            return $contract;
        });
    }

    /** The terms as they stand now, for a contract to keep. @return array<string, mixed> */
    public static function terms(ServicePlan $plan): array
    {
        return ['name' => $plan->name, 'work' => $plan->workLines(), 'not_included' => $plan->not_included, 'months' => $plan->months, 'visits' => $plan->visits, 'pay_parts' => $plan->pay_parts, 'callouts' => $plan->callouts,
            'labour_bp' => $plan->labour_bp, 'parts_bp' => $plan->parts_bp, 'text' => (string) ContractRules::get('text_version')];
    }

    /** The provider says yes: both have a contract. @throws ContractException */
    public static function accept(string $businessId, string $number, User $by): ServiceContract
    {
        self::late(self::asked($businessId, $number));

        return self::under(self::asked($businessId, $number), function (ServiceContract $c) use ($businessId, $by) {
            if ($c->state === ServiceContract::ACTIVE) {
                return;
            }

            $c->state === ServiceContract::ASKED || throw new ContractException($c->closed_by === 'buyer' ? 'taken_back' : 'late');
            $c->user_id === null && throw new ContractException('buyer_gone');
            $c->provider?->isActive() || throw new ContractException('not_bookable');
            $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
            $starts = CarbonImmutable::parse($c->wish_month->toDateString(), 'Asia/Dhaka');
            $before = $c->renewed_from_id === null ? null : ServiceContract::query()->find($c->renewed_from_id);

            if ($before?->ends_on !== null && $before->state !== ServiceContract::CANCELLED) {
                $starts = CarbonImmutable::parse($before->ends_on->toDateString(), 'Asia/Dhaka')->addDay();
            }

            $starts = $starts->lt($today) ? $today : $starts;
            [$months, $visits] = [(int) $c->term('months'), (int) $c->term('visits')];
            $c->forceFill(['state' => ServiceContract::ACTIVE, 'answered_at' => now(), 'answered_by' => $by->getKey(), 'starts_on' => $starts->toDateString(), 'ends_on' => $starts->addMonthsNoOverflow($months)->subDay()->toDateString()])->save();

            foreach (SaleBuilder::spread($c->price_paisa, array_fill(0, $visits, 1)) as $i => $paisa) {
                $due = $starts->startOfMonth()->addMonths(intdiv($i * $months, $visits));
                (new ContractVisit)->forceFill(['service_contract_id' => $c->getKey(), 'no' => $i + 1, 'due_month' => $due->toDateString(), 'worth_paisa' => $paisa, 'told_at' => $due->lte($today) ? now() : null])->save();
            }

            ContractBooks::begin($c, (string) $by->getKey());
            self::audit($c, 'accepted', $businessId);
            DB::afterCommit(fn () => ContractNotices::buyer($c, 'accepted'));
        });
    }

    /** The provider says no, with a reason the buyer reads. @throws ContractException */
    public static function refuse(string $businessId, string $number, User $by, string $why): ServiceContract
    {
        return self::under(self::asked($businessId, $number), function (ServiceContract $c) use ($businessId, $by, $why) {
            if ($c->state === ServiceContract::CANCELLED) {
                return;
            }

            $c->state === ServiceContract::ASKED || throw new ContractException('state');
            $c->forceFill(['answered_at' => now(), 'answered_by' => $by->getKey()]);
            self::close($c, 'provider', $why);
            self::audit($c, 'refused', $businessId);
            DB::afterCommit(fn () => ContractNotices::buyer($c, 'refused', more: ['why' => $why]));
        });
    }

    /** The buyer no longer wants it, before an answer. @throws ContractException */
    public static function takeBack(User $buyer, string $number): ServiceContract
    {
        return self::withdraw(self::own($buyer, $number));
    }

    /** @throws ContractException */
    private static function withdraw(string $id): ServiceContract
    {
        return self::under($id, function (ServiceContract $c) {
            if ($c->state === ServiceContract::CANCELLED) {
                return;
            }

            $c->state === ServiceContract::ASKED || throw new ContractException('state');
            self::close($c, 'buyer', null);
            DB::afterCommit(fn () => ContractNotices::provider($c, 'taken_back'));
        });
    }

    /** No answer in time. False when it is not so. */
    public static function late(string $id): bool
    {
        $done = false;
        self::under($id, function (ServiceContract $c) use (&$done) {
            if ($done = $c->state === ServiceContract::ASKED && $c->answer_by?->isPast() === true) {
                self::close($c, 'system', null);
                DB::afterCommit(function () use ($c) {
                    ContractNotices::buyer($c, 'late');
                    ContractNotices::provider($c, 'late');
                });
            }
        });

        return $done;
    }

    // ------------------------------------------------------------ early end

    /** One of the two ends it before its last day. @param string $side buyer or provider @throws ContractException */
    public static function end(string $id, string $side, string $why, User $by): ServiceContract
    {
        return self::under($id, function (ServiceContract $c) use ($side, $why) {
            if ($c->state === ServiceContract::CANCELLED && $c->ran()) {
                return;
            }

            $c->isActive() || throw new ContractException('state');
            $c->visits()->where('state', ContractVisit::BOOKED)->exists() && throw new ContractException('visit_waits');
            $c->visits()->whereIn('state', ContractVisit::OPEN)->update(['state' => ContractVisit::SKIPPED, 'updated_at' => now()]);
            $worked = max(0, $c->paid() - $c->worked());
            $c->forceFill(['back_worked_paisa' => $worked] + ($worked > 0 ? [] : ['back_paisa' => 0, 'settled_at' => now()]));
            self::close($c, $side, $why);
            self::audit($c, 'ended_early', (string) $c->business_id, ['side' => $side]);
            DB::afterCommit(function () use ($c, $side) {
                ContractBooks::follow((string) $c->getKey());
                $side === 'buyer' ? ContractNotices::provider($c, 'ended_early') : ContractNotices::buyer($c, 'ended_early');
            });
        });
    }

    /** The provider writes how much goes back. @throws ContractException */
    public static function offerBack(string $businessId, string $number, int $paisa): ServiceContract
    {
        return self::under(self::asked($businessId, $number), function (ServiceContract $c) use ($businessId, $paisa) {
            self::mustBeOpen($c);
            $paisa >= 0 && $paisa <= $c->back_worked_paisa || throw new ContractException('back_over', ['most' => Money::show((int) $c->back_worked_paisa)], 'back');

            if ($c->back_paisa === $paisa) {
                return;
            }

            $c->forceFill(['back_paisa' => $paisa, 'back_said_at' => now(), 'back_agreed_at' => null])->save();
            self::audit($c, 'back_offered', $businessId);
            DB::afterCommit(fn () => ContractNotices::buyer($c, 'back_offered', '.'.$paisa));
        });
    }

    /** The buyer says yes to less than what was worked out. @param int $seen the sum the page showed @throws ContractException */
    public static function agreeBack(User $buyer, string $number, int $seen): ServiceContract
    {
        return self::under(self::own($buyer, $number), function (ServiceContract $c) use ($seen) {
            self::mustBeOpen($c);
            $c->back_paisa === $seen || throw new ContractException('back_moved');

            if ($c->back_agreed_at !== null) {
                return;
            }

            // Nothing goes back: with the yes it is settled.
            $c->forceFill(['back_agreed_at' => now()] + ($seen === 0 ? ['settled_at' => now()] : []))->save();
            self::audit($c, 'back_agreed', (string) $c->business_id);
            DB::afterCommit(function () use ($c) {
                ContractBooks::follow((string) $c->getKey());
                ContractNotices::provider($c, 'back_agreed', '.'.$c->back_paisa);
            });
        });
    }

    /** May the provider write down that it was given back: it is all that was worked out, or the buyer said yes to the sum. */
    public static function mayGiveBack(ServiceContract $c): bool
    {
        return $c->state === ServiceContract::CANCELLED && $c->ran() && $c->settled_at === null && $c->back_paisa > 0 && ($c->back_paisa === $c->back_worked_paisa || $c->back_agreed_at !== null);
    }

    /** The provider gave it back by hand. @throws ContractException|Throwable */
    public static function giveBack(string $businessId, string $number, string $method, User $by): ServiceContract
    {
        return self::under(self::asked($businessId, $number), function (ServiceContract $c) use ($businessId, $method, $by) {
            if ($c->settled_at !== null) {
                return;
            }

            self::mayGiveBack($c) || throw new ContractException('back_waits', field: 'method');
            $c->forceFill(['settled_at' => now(), 'settled_by' => $by->getKey(), 'back_method' => $method])->save();
            ContractBooks::over($c, (int) $c->back_paisa, $method, (string) $by->getKey());
            self::audit($c, 'back_given', $businessId);
            DB::afterCommit(fn () => ContractNotices::buyer($c, 'back_given', '.'.now()->timestamp));
        });
    }

    // ---------------------------------------------------------------- renew

    public static function mayRenew(ServiceContract $c): bool
    {
        return self::near($c) && ! $c->renewals()->exists();
    }

    /** What a renewal would change: the terms and the price of today beside those of the contract. @return array<string, array{0: mixed, 1: mixed}> only what is another */
    public static function difference(ServiceContract $c, ServicePlan $plan): array
    {
        $new = self::terms($plan) + ['price' => $plan->unitPaisa($c->units_count) * $c->units_count];
        $old = (array) $c->terms + ['price' => $c->price_paisa];
        $out = [];

        foreach (['price', 'name', 'months', 'visits', 'work', 'not_included', 'pay_parts', 'callouts', 'labour_bp', 'parts_bp'] as $key) {
            ($old[$key] ?? null) === ($new[$key] ?? null) || $out[$key] = [$old[$key] ?? null, $new[$key] ?? null];
        }

        return $out;
    }

    /** The same units at the same place for another term, by the package of today. The provider confirms it like any other. @throws ContractException */
    public static function renew(User $buyer, string $number, int $seen, string $formKey): ServiceContract
    {
        $c = ServiceContract::query()->with('units')->findOrFail(self::own($buyer, $number));
        $plan = $c->service_plan_id === null ? null : Plans::find((string) $c->service_plan_id);
        $plan === null && throw new ContractException('plan_gone');
        $office = $c->service_office_id === null ? null : ServiceOffice::query()->find($c->service_office_id);

        return self::ask($buyer, $plan, ['units' => $c->units->pluck('name')->all(), 'district' => $c->district, 'upazila' => $c->upazila, 'address' => $c->address, 'wish_month' => CarbonImmutable::parse(max($c->ends_on->copy()->addDay()->toDateString(), CarbonImmutable::now('Asia/Dhaka')->toDateString()))->toDateString(),
            'seen' => $seen, 'form_key' => $formKey, 'renewed_from' => $c, 'office_place' => $c->service_office_place_id], $office);
    }

    /** Its last days, or over a short while ago. */
    private static function near(ServiceContract $c): bool
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $ends = $c->ends_on?->toDateString();

        return match ($c->state) {
            ServiceContract::ACTIVE => $ends <= $today->addDays(ContractRules::get('ending_days'))->toDateString(),
            ServiceContract::ENDED => $ends >= $today->subDays(ContractRules::get('renew_after_days'))->toDateString(),
            default => false,
        };
    }

    // ------------------------------------------------------------ the clock

    /** The term is over. False while it is not, or while a visit is still going on. */
    public static function finish(string $id): bool
    {
        $done = false;
        self::under($id, function (ServiceContract $c) use (&$done) {
            if (! $c->isActive() || $c->ends_on->toDateString() >= CarbonImmutable::now('Asia/Dhaka')->toDateString() || $c->visits()->where('state', ContractVisit::BOOKED)->exists()) {
                return;
            }

            $done = true;
            $c->visits()->where('state', ContractVisit::DUE)->update(['state' => ContractVisit::MISSED, 'updated_at' => now()]);
            $c->forceFill(['state' => ServiceContract::ENDED, 'closed_at' => now(), 'closed_by' => 'system'])->save();
            DB::afterCommit(function () use ($c) {
                ContractBooks::follow((string) $c->getKey());
                ContractNotices::buyer($c, 'ended');
                ContractNotices::provider($c, 'ended');
            });
        });

        return $done;
    }

    /** The job: late answers, visits that are due or whose month went by, the last days, the end, and what is still to be written in the books. @return array<string, int> */
    public static function run(): array
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $most = (int) ContractRules::get('job_batch');
        $done = ['late' => 0, 'visits' => 0, 'ending' => 0, 'ended' => 0, 'books' => 0];
        $each = function (string $key, iterable $ids, Closure $do) use (&$done): void {
            foreach ($ids as $id) {
                try {
                    $done[$key] += $do((string) $id) ? 1 : 0;
                } catch (Throwable $e) {
                    Log::warning('service_contracts.job failed', ['about' => $key, 'contract' => (string) $id, 'error' => $e->getMessage()]);
                }
            }
        };

        $each('late', ServiceContract::query()->where('state', ServiceContract::ASKED)->where('answer_by', '<=', now())->orderBy('answer_by')->limit($most)->pluck('id'), self::late(...));
        $each('visits', ContractVisits::toLookAt()->limit($most)->pluck('service_contract_id')->unique(), ContractVisits::look(...));
        $each('ended', ServiceContract::query()->where('state', ServiceContract::ACTIVE)->where('ends_on', '<', $today)->orderBy('ends_on')->limit($most)->pluck('id'), self::finish(...));
        $each('ending', ServiceContract::query()->where('state', ServiceContract::ACTIVE)->whereNull('end_told_at')->whereBetween('ends_on', [$today, CarbonImmutable::parse($today)->addDays(ContractRules::get('ending_days'))->toDateString()])->limit($most)->pluck('id'), self::ending(...));
        $each('books', ServiceContract::query()->where('in_books', true)->where(fn ($q) => $q->whereHas('visits', fn ($v) => $v->where('state', ContractVisit::DONE)->whereNull('voucher_id')->where('worth_paisa', '>', 0))
            ->orWhere(fn ($w) => $w->whereNull('end_voucher_id')->where(fn ($s) => $s->where('state', ServiceContract::ENDED)->orWhere(fn ($e) => $e->where('state', ServiceContract::CANCELLED)->whereNotNull('settled_at')))
                ->whereHas('visits', fn ($v) => $v->where('kind', ContractVisit::VISIT)->where('state', '!=', ContractVisit::DONE)->where('worth_paisa', '>', 0))))
            ->orderBy('updated_at')->limit($most)->pluck('id'), ContractBooks::follow(...));

        return $done;
    }

    private static function ending(string $id): bool
    {
        self::under($id, function (ServiceContract $c) {
            if ($c->end_told_at === null) {
                $c->forceFill(['end_told_at' => now()])->save();
                DB::afterCommit(function () use ($c) {
                    ContractNotices::buyer($c, 'ending');
                    ContractNotices::provider($c, 'ending');
                });
            }
        });

        return true;
    }

    /** M01.05 The buyer's account is deleted: what waits is taken back, what runs is ended, and the person goes out of all of them. In AccountDeletion's transaction, after the bookings. */
    public static function forget(string $userId, string $erased): void
    {
        $user = User::query()->findOrFail($userId);

        foreach (ServiceContract::query()->where('user_id', $userId)->whereIn('state', [ServiceContract::ASKED, ServiceContract::ACTIVE])->orderBy('id')->get() as $c) {
            ContractVisits::follow((string) $c->getKey());
            // A visit that has begun goes on for the provider; the contract ends all the same.
            $c->visits()->where('state', ContractVisit::BOOKED)->update(['state' => ContractVisit::SKIPPED]);
            $c->state === ServiceContract::ASKED ? self::withdraw((string) $c->getKey()) : self::end((string) $c->getKey(), 'buyer', (string) __('service_contracts.account_closed', [], 'bn'), $user);
        }

        $mine = ServiceContract::query()->where('user_id', $userId);
        ContractUnit::query()->whereIn('service_contract_id', (clone $mine)->select('id'))->update(['name' => $erased]);
        $mine->update(['buyer_name' => $erased, 'address' => '', 'words' => null]);
    }

    // ---------------------------------------------------------- who and what

    /** The contracts this person may read: their own, and those of an office they asked for or have a say in (approve, pay, manage). Who left an office reads nothing of it. */
    public static function readBy(User $user): Builder
    {
        return self::of($user, ['can_approve', 'can_pay', 'can_manage']);
    }

    /** The id of a contract this person may do something with: their own, or one of an office they asked for or may approve for. */
    public static function own(User $user, string $number): string
    {
        return (string) self::of($user, ['can_approve'])->where('number', $number)->select('id')->firstOrFail()->getKey();
    }

    /** @param list<string> $rights one of them is enough for a contract of an office that somebody else asked for */
    private static function of(User $user, array $rights): Builder
    {
        $people = fn () => OfficePerson::query()->where('user_id', $user->getKey())->where('state', OfficePerson::ACTIVE)->select('service_office_id');

        return ServiceContract::query()->where(fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('user_id', $user->getKey())->where(fn (Builder $o) => $o->whereNull('service_office_id')->orWhereIn('service_office_id', $people())))
            ->orWhereIn('service_office_id', $people()->where(fn (Builder $r) => array_map(fn (string $right) => $r->orWhere($right, true), $rights))));
    }

    /** Somebody left an office: what they had asked for goes on to somebody else of it. Called by OfficePeople. */
    public static function handOver(string $officeId, string $from, string $to): void
    {
        ServiceContract::query()->where('service_office_id', $officeId)->where('user_id', $from)->update(['user_id' => $to]);
    }

    /** The id of a contract of this business. */
    public static function asked(string $businessId, string $number): string
    {
        return (string) ServiceContract::query()->where('business_id', $businessId)->where('number', $number)->select('id')->firstOrFail()->getKey();
    }

    /** With the contract locked. @param Closure(ServiceContract): void $do */
    public static function under(string $id, Closure $do): ServiceContract
    {
        return DB::transaction(function () use ($id, $do) {
            $c = ServiceContract::query()->lockForUpdate()->findOrFail($id);
            $do($c);

            return $c;
        });
    }

    /** What was done stands in the business's log with the number of the contract, without a sum and without the buyer. @param array<string, mixed> $meta */
    public static function audit(ServiceContract $c, string $what, string $businessId, array $meta = []): void
    {
        Audit::record('commerce.service.contract.'.$what, $c, summary: __('service_contracts.audit.'.$what, ['number' => $c->number], 'bn'), meta: $meta, business: $businessId);
    }

    /** May this person ask for one more. @throws ContractException */
    private static function mayAsk(User $user): void
    {
        $user->status === 'active' && $user->mobile_verified_at !== null || throw new ContractException('prove');
        ServiceSettings::get('open') || throw new ContractException('closed');
        $most = (int) ContractRules::get('open_per_person');
        ServiceContract::query()->where('user_id', $user->getKey())->where('state', ServiceContract::ASKED)->count() >= $most && throw new ContractException('many_open', ['count' => Display::number($most)]);
    }

    private static function mustBeOpen(ServiceContract $c): void
    {
        $c->state === ServiceContract::CANCELLED && $c->ran() || throw new ContractException('state');
        $c->settled_at === null || throw new ContractException('settled');
    }

    private static function close(ServiceContract $c, string $side, ?string $why): void
    {
        $c->forceFill(['state' => ServiceContract::CANCELLED, 'answer_by' => null, 'closed_at' => now(), 'closed_by' => $side, 'close_reason' => $why === null ? null : mb_substr($why, 0, 300)])->save();
    }

    /** SC-YYMMDD-0001; inside a transaction, after all other locks. */
    private static function number(): string
    {
        DB::select("SELECT pg_advisory_xact_lock(hashtext('service_contracts.number'))");
        $stem = 'SC-'.CarbonImmutable::now('Asia/Dhaka')->format('ymd').'-';
        $last = ServiceContract::query()->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) substr((string) $last, strlen($stem)) + 1), 4, '0', STR_PAD_LEFT);
    }
}
