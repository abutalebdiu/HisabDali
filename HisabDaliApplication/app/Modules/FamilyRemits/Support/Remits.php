<?php

namespace App\Modules\FamilyRemits\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Family\Support\FamilyCosts;
use App\Modules\Family\Support\FamilyException;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\Family\Support\Members;
use App\Modules\FamilyRemits\Models\FamilyRemit;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M53.04 The only writer of family_remits. The taka that came is an income on
 * 4070 through CategoryVouchers, the incentive its own line on the same
 * heading: typed as it came, never worked out. The row beside it says who
 * sent it and keeps the rest encrypted. When the entry is put right anywhere
 * in the panel the row follows (follow(), called by FamilyCosts::follow()
 * from Vouchers::correct); an entry that was taken back counts nowhere,
 * because every figure asks for posted vouchers.
 *
 * Added by hand (batch 33).
 */
final class Remits
{
    /** "Money sent from abroad" of the chart of a home. */
    public const HEAD = '4070';

    /** Rows whose entry stands in the books. */
    public static function query(Business $business): Builder
    {
        return FamilyRemit::query()->withoutGlobalScope('business')->where('family_remits.business_id', $business->getKey())->whereHas('voucher', fn ($v) => $v->where('status', Voucher::POSTED))->with(['voucher', 'member', 'party']);
    }

    /**
     * @param  array{day: string, account: string, paisa: int, incentive_paisa: ?int, member_id: ?string, party_id: ?string, new_name: ?string, words: ?string, key?: ?string}  $data  and FamilyRemit::CONTENT
     *
     * @throws FamilyException
     */
    public static function record(Business $business, FamilyRights $rights, array $data, string $userId): FamilyRemit
    {
        return DB::transaction(function () use ($business, $rights, $data, $userId) {
            blank($data['key'] ?? null) || DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['family.form.'.strtolower((string) $data['key'])]);
            $voucher = CategoryVouchers::record($business, 'income', self::input($business, $rights, $data), $userId);

            // The same form sent again gives the first one back.
            if (! $voucher->wasRecentlyCreated && ($have = self::rows($business)->where('voucher_id', $voucher->getKey())->first()) !== null) {
                return $have;
            }

            $remit = new FamilyRemit;
            $remit->forceFill(['business_id' => $business->getKey(), 'voucher_id' => $voucher->getKey(), 'created_by' => $userId] + self::said($business, $data))->save();
            Audit::record('home.family.remit.recorded', $remit, summary: __('family_remits.audit.recorded', ['number' => $voucher->number], 'bn'), business: $business);

            return $remit;
        });
    }

    /** Put right: the entry only when the day, the place, a sum or the words changed; who sent it and the rest always. */
    public static function change(Business $business, FamilyRights $rights, FamilyRemit $remit, array $data, string $userId): FamilyRemit
    {
        return DB::transaction(function () use ($business, $rights, $remit, $data, $userId) {
            [$remit, $old] = self::locked($business, $remit);

            if (self::isPlain($old) && self::differs($old, $remit, $data)) {
                self::mayReverse();
                [$header, $lines] = CategoryVouchers::build('income', self::input($business, $rights, $data));
                // follow() moves the row and fits what was ticked to the new sum.
                Vouchers::correct($old, (string) __('family.reasons.corrected', [], 'bn'), $header, $lines, $userId);
                $remit->refresh();
            } elseif (! self::isPlain($old)) {
                $data['incentive_paisa'] = $remit->said('incentive_paisa');
            }

            $remit->forceFill(self::said($business, $data))->save();
            Audit::record('home.family.remit.changed', $remit, summary: __('family_remits.audit.changed', ['number' => $remit->voucher()->value('number')], 'bn'), business: $business);

            return $remit;
        });
    }

    /** What was ticked "from this money" is free again by itself: a use counts only while both entries stand. */
    public static function undo(Business $business, FamilyRemit $remit, string $reason, string $userId): void
    {
        DB::transaction(function () use ($business, $remit, $reason, $userId) {
            [, $voucher] = self::locked($business, $remit);
            self::mayReverse();
            Vouchers::reverse($voucher, $reason, $userId);
        });
    }

    /** An income on 4070 that was written on another page gets its row, still without a sender. */
    public static function adopt(Business $business, string $voucherId, string $userId): FamilyRemit
    {
        abort_unless(Str::isUuid($voucherId) && in_array($voucherId, array_column(self::unnamed($business), 'id'), true), 404);
        DB::table('family_remits')->insertOrIgnore(['id' => (string) Str::uuid7(), 'business_id' => $business->getKey(), 'voucher_id' => $voucherId, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);

        return self::rows($business)->where('voucher_id', $voucherId)->firstOrFail();
    }

    /** The row follows its corrected entry (Vouchers::correct), whatever page corrected it. */
    public static function follow(Voucher $old, Voucher $new): void
    {
        $remit = FamilyRemit::query()->withoutGlobalScope('business')->where('voucher_id', $old->getKey())->first();

        if ($remit === null || FamilyRemit::query()->withoutGlobalScope('business')->where('voucher_id', $new->getKey())->exists()) {
            return;
        }

        $data = $remit->content();
        $came = RemitBook::cameOf([(string) $new->getKey()])[(string) $new->getKey()] ?? 0;
        // Corrected on another page: the incentive cannot be more than all that came.
        $data['incentive_paisa'] = isset($data['incentive_paisa']) ? min((int) $data['incentive_paisa'], $came) : null;
        $remit->forceFill(['voucher_id' => $new->getKey(), 'data' => json_encode($data, JSON_UNESCAPED_UNICODE)])->save();
        RemitUses::fitRemit($remit);
    }

    /** Entries on 4070 of the books that have no row here. @return list<array{id: string, day: string, paisa: int}> */
    public static function unnamed(Business $business): array
    {
        return DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $business->getKey())->where('a.code', self::HEAD)->where('l.is_closing', false)->where('v.status', Voucher::POSTED)->where('v.voucher_type', 'income')
            ->whereNotIn('v.id', DB::table('family_remits')->where('business_id', $business->getKey())->select('voucher_id'))
            ->groupBy('v.id', 'v.voucher_date')->havingRaw('sum(l.credit - l.debit) > 0')->orderByDesc('v.voucher_date')->limit(50)->selectRaw('v.id, v.voucher_date as day, sum(l.credit - l.debit) as paisa')->get()
            ->map(fn ($r) => ['id' => (string) $r->id, 'day' => substr((string) $r->day, 0, 10), 'paisa' => (int) $r->paisa])->all();
    }

    /** Written as the form here writes: only lines on 4070, all of it into one place. */
    public static function isPlain(Voucher $voucher): bool
    {
        $lines = $voucher->loadMissing(['lines.account' => fn ($q) => $q->withoutGlobalScope('business')])->lines;
        $heads = $lines->where('line_kind', VoucherLine::ACCOUNT);

        return $voucher->voucher_type === 'income' && $voucher->party_id === null && $lines->where('line_kind', VoucherLine::PAYMENT)->count() === 1 && $lines->count() === $heads->count() + 1
            && $heads->count() <= 2 && $heads->every(fn (VoucherLine $l) => $l->account?->code === self::HEAD && $l->operation_id === null && $l->asset_id === null) && (int) $voucher->total_paisa === (int) $voucher->paid_paisa;
    }

    /** Who may have sent it: members of the family, then people of the list. @return array<string, array<string, string>> group => ["m:id" => name] */
    public static function senders(Business $business, ?FamilyRemit $remit = null): array
    {
        $members = collect(Members::options($business, $remit?->member_id))->mapWithKeys(fn ($n, $id) => ['m:'.$id => $n])->all();
        $parties = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pickable($remit?->party_id)->orderBy('name')->limit(500)->get()->mapWithKeys(fn (Party $p) => ['p:'.$p->getKey() => (string) $p->name])->all();

        return array_filter(['members' => $members, 'people' => $parties]);
    }

    /** M01.05: what is known of money from abroad in the families of this owner, that are closed now. */
    public static function forget(string $userId): void
    {
        DB::table('family_remits')->whereIn('business_id', Business::query()->where('owner_id', $userId)->where('status', 'closed')->select('id'))->update(['data_enc' => null, 'party_id' => null, 'updated_at' => now()]);
    }

    // ------------------------------------------------------------- inside

    private static function rows(Business $business): Builder
    {
        return FamilyRemit::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    /** @return array{0: FamilyRemit, 1: Voucher} */
    private static function locked(Business $business, FamilyRemit $remit): array
    {
        $voucher = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($remit->voucher_id)->lockForUpdate()->firstOrFail();

        if (! $voucher->isPosted()) {
            throw new FamilyException('family_remits.errors.gone');
        }

        return [self::rows($business)->whereKey($remit->getKey())->firstOrFail(), $voucher];
    }

    private static function mayReverse(): void
    {
        if (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner()) {
            throw new FamilyException('not_yours');
        }
    }

    /** @return array<string, mixed> what CategoryVouchers takes */
    private static function input(Business $business, FamilyRights $rights, array $data): array
    {
        $head = Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', self::HEAD)->value('id') ?? throw new FamilyException('family_remits.errors.heading');

        if (! isset(FamilyCosts::places($business, $rights)[(string) $data['account']])) {
            throw new FamilyException('unknown_place', 'account');
        }

        $more = (int) ($data['incentive_paisa'] ?? 0);
        $lines = [['account_id' => (string) $head, 'amount_paisa' => (int) $data['paisa']]];
        $more > 0 && $lines[] = ['account_id' => (string) $head, 'amount_paisa' => $more, 'description' => (string) __('family_remits.incentive', [], 'bn')];

        return ['voucher_date' => $data['day'], 'notes' => $data['words'] ?? null, 'client_uuid' => $data['key'] ?? null, 'lines' => $lines, 'payments' => [['account_id' => (string) $data['account'], 'amount_paisa' => (int) $data['paisa'] + $more]]];
    }

    private static function differs(Voucher $old, FamilyRemit $remit, array $data): bool
    {
        $pay = $old->lines->firstWhere('line_kind', VoucherLine::PAYMENT);
        $more = (int) ($remit->said('incentive_paisa') ?? 0);

        return $old->voucher_date->format('Y-m-d') !== $data['day'] || (string) $pay->account_id !== (string) $data['account'] || (int) $old->total_paisa - $more !== (int) $data['paisa']
            || $more !== (int) ($data['incentive_paisa'] ?? 0) || (string) $old->notes !== (string) ($data['words'] ?? '');
    }

    /** Columns of the row out of the form. @return array<string, mixed> */
    private static function said(Business $business, array $data): array
    {
        $all = array_sum(array_column((array) ($data['purposes'] ?? []), 'paisa'));

        if ($all > (int) $data['paisa'] + (int) ($data['incentive_paisa'] ?? 0)) {
            throw new FamilyException('family_remits.errors.purposes', 'purposes');
        }

        [$member, $party] = [$data['member_id'] ?? null, $data['party_id'] ?? null];

        if ($member !== null && ! Members::query($business)->whereKey($member)->exists()) {
            throw new FamilyException('unknown_member', 'sender');
        }
        if ($party !== null && ! Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($party)->exists()) {
            throw new FamilyException('unknown_member', 'sender');
        }

        if ($member === null && $party === null) {
            $party = self::person($business, (string) ($data['new_name'] ?? ''));
        }

        return ['member_id' => $member, 'party_id' => $party, 'data' => json_encode(array_filter(array_intersect_key($data, array_flip(FamilyRemit::CONTENT)), fn ($v) => $v !== null && $v !== '' && $v !== []), JSON_UNESCAPED_UNICODE)];
    }

    /** A person written on the spot; the same name again is the same person. */
    private static function person(Business $business, string $name): string
    {
        $name = Str::squish($name);
        $name === '' && throw new FamilyException('family_remits.errors.sender', 'sender');
        $known = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereRaw('lower(name) = ?', [mb_strtolower($name)])->orderBy('created_at')->first();

        if ($known !== null) {
            return (string) $known->getKey();
        }

        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => $business->getKey()])->save();
        Audit::record('core.party.party.created', $party, summary: __('family_remits.audit.person', [], 'bn'), business: $business);

        return (string) $party->getKey();
    }
}
