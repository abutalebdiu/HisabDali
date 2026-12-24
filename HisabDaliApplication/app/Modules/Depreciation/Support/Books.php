<?php

namespace App\Modules\Depreciation\Support;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Depreciation\Models\AssetBook;
use App\Modules\Depreciation\Models\DepreciationTerm;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M33.05 Puts the cost of an asset in the books, once, with the rule of its
 * depreciation; changes the rule; takes both back.
 *
 * plan() works everything out and writes nothing: the person sees it and
 * confirms, and open() works it out again under the lock. Nothing is
 * depreciated without a rule somebody confirmed. The day the rule begins is
 * the day of the first use, but never before the first year of the setting
 * and never in a closed year; what was lost before that day is typed or
 * worked out, and stands on 1490 from the start.
 *
 * The only writer of asset_books and asset_depreciation_terms (with
 * DepreciationKeeper). The row of the business is locked first, as every
 * writer of this module does. Added by hand (batch 25).
 */
final class Books
{
    /** Lock the business: everything of this module goes one after the other. */
    public static function lock(Business $business): Business
    {
        // Batch 30 (M48.05): the funds of a mosque come before the business, as for every payment.
        \App\Modules\Funds\Support\Funds::lockAll((string) $business->getKey());

        return Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  array{way: string, account_id?: ?string, cost_paisa: int, bought_on: string, used_from: string, method: string, rate_bp?: ?int, life_months?: ?int, residual_paisa?: int,
     *               opening_paisa?: ?int, paid_paisa?: int, payment_account_id?: ?string, party_id?: ?string, not_price?: bool}  $data
     * @return array{way: string, account: Account, cost: int, term: DepreciationTerm, opening: int, worked_out: bool, day: ?string, lines: list<array{code?: string, account_id?: string, side: string, paisa: int, asset: bool, party_id?: ?string}>, due: int, about: int}
     *
     * @throws DepreciationException
     */
    public static function plan(Business $business, Asset $asset, array $data): array
    {
        $id = (string) $business->getKey();
        self::mayStand($business, $asset);
        $there = BookLedger::of($id, [(string) $asset->getKey()])[(string) $asset->getKey()];
        $way = $there['cost'] > 0 ? AssetBook::TAGGED : $data['way'];
        $today = DepreciationSettings::today();
        [$bought, $used] = [$data['bought_on'], $data['used_from']];

        if ($there['cost'] < 0 || $there['lost'] !== 0) {
            throw new DepreciationException('odd_there', [], 'way');
        }
        if (! in_array($way, AssetBook::WAYS, true) || ($way === AssetBook::TAGGED && $there['cost'] === 0)) {
            throw new DepreciationException('nothing_there', [], 'way');
        }
        if (($cost = $way === AssetBook::TAGGED ? $there['cost'] : (int) $data['cost_paisa']) <= 0) {
            throw new DepreciationException('cost', [], 'cost');
        }
        if ($used < $bought || $used > $today) {
            throw new DepreciationException('used_from', [], 'used_from');
        }

        self::notBoughtAsExpense($id, $asset, $cost, (bool) ($data['not_price'] ?? false));

        $account = $way === AssetBook::TAGGED ? Account::withoutGlobalScope('business')->findOrFail((string) collect($there['by'])->sortDesc()->keys()->first()) : self::account($business, $asset, $data['account_id'] ?? null);
        $set = DepreciationSettings::of($business);
        $lock = DepreciationSettings::lockDate($business);
        $open = $lock === null ? '2000-01-01' : DepreciationSettings::dayAfter($lock);

        if ($way === AssetBook::NOW && ($bought < $open || $bought < $set['start_on'])) {
            throw new DepreciationException('now_too_old', ['date' => self::day(max($open, $set['start_on']))], 'way');
        }

        $from = max($used, $open, $set['start_on']);
        $term = self::term($asset, $data, $cost, $used, $from);
        [$opening, $worked] = self::opening($business, $term, $data['opening_paisa'] ?? null);
        $term->opening_paisa = $opening;
        $due = 0;
        $lines = [];
        $line = fn (string $side, int $paisa, array $on, bool $named = false, ?string $party = null) => ['side' => $side, 'paisa' => $paisa, 'asset' => $named, 'party_id' => $party] + $on;
        $on = ['account_id' => (string) $account->getKey()];
        $day = $from;

        if ($way !== AssetBook::TAGGED) {
            $lines[] = $line('debit', $cost, $on, true);
        }
        if ($opening > 0) {
            $lines[] = $line('credit', $opening, ['code' => DepreciationSettings::ACCUMULATED], true);
        }

        if ($way === AssetBook::NOW) {
            $day = $bought;
            $paid = (int) ($data['paid_paisa'] ?? 0);
            $due = $cost - $paid;

            if ($paid < 0 || $due < 0) {
                throw new DepreciationException('paid_more', [], 'paid');
            }
            if ($due > 0 && empty($data['party_id'])) {
                throw new DepreciationException('seller', [], 'party_id');
            }
            if ($paid > 0) {
                $lines[] = $line('credit', $paid, ['account_id' => (string) self::money($id, $data['payment_account_id'] ?? null)->getKey()]);
            }
            if ($due > 0) {
                $lines[] = $line('credit', $due, ['code' => DepreciationSettings::PAYABLE], party: (string) $data['party_id']);
            }
        } elseif ($way === AssetBook::BEFORE) {
            $lines[] = $line('credit', $cost - $opening, ['code' => DepreciationSettings::OPENING]);
        } else {
            if ($way === AssetBook::UNTAGGED) {
                $lines[] = $line('credit', $cost, $on);
                $stands = BookLedger::untaggedFrom($id, (string) $account->getKey(), $cost, max($bought, $open))
                    ?? throw new DepreciationException('not_there', ['account' => $account->optionLabel(), 'amount' => Money::show(max(0, BookLedger::untagged($id, (string) $account->getKey())))], 'way');
                $day = $opening > 0 ? max($stands, $from) : $stands;
            }
            if ($opening > 0) {
                $lines[] = $line('debit', $opening, ['code' => DepreciationSettings::OPENING]);
            }
        }

        $lines = array_values(array_filter($lines, fn (array $l) => $l['paisa'] > 0));

        return ['way' => $way, 'account' => $account, 'cost' => $cost, 'term' => $term, 'opening' => $opening, 'worked_out' => $worked, 'day' => $lines === [] ? null : $day, 'lines' => $lines, 'due' => $due,
            'about' => $way === AssetBook::TAGGED ? $opening : $cost];
    }

    /** @param array<string, mixed> $data as plan(), with form_key @throws DepreciationException */
    public static function open(Business $business, Asset $asset, array $data, ?string $userId): AssetBook
    {
        if (! Str::isUuid($data['form_key'] ?? null)) {
            throw new DepreciationException('form');
        }

        return DB::transaction(function () use ($business, $asset, $data, $userId) {
            $b = self::lock($business);
            $id = (string) $b->getKey();
            $before = AssetBook::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', strtolower($data['form_key']))->first();

            if ($before !== null) {
                return $before;
            }

            $asset = Asset::withoutGlobalScope('business')->where('business_id', $id)->whereKey($asset->getKey())->lockForUpdate()->firstOrFail();
            Account::withoutGlobalScope('business')->where('business_id', $id)->exists() || BusinessBooks::setUp($b);
            $plan = self::plan($b, $asset, $data);
            DepreciationSettings::settle($b);

            $book = new AssetBook;
            $book->forceFill(['business_id' => $id, 'asset_id' => $asset->getKey(), 'way' => $plan['way'], 'account_id' => $plan['account']->getKey(), 'bought_on' => $data['bought_on'], 'used_from' => $data['used_from'],
                'state' => AssetBook::ACTIVE, 'form_key' => strtolower($data['form_key']), 'created_by' => $userId])->save();

            if ($plan['lines'] !== []) {
                $book->forceFill(['voucher_id' => self::write($b, $asset, $plan['day'], $plan['lines'], $plan['about'], $plan['due'], (string) $book->getKey(), $userId)->getKey()])->save();
            }

            self::save($plan['term'], $book, 1, $data['note'] ?? null, $userId);
            $missing = array_filter(['purchase_date' => $data['bought_on'], 'purchase_cost_paisa' => $plan['cost']], fn ($v, string $k) => $asset->{$k} === null, ARRAY_FILTER_USE_BOTH);
            $missing === [] || AssetRegister::update($asset, $missing, $asset->typeAttributes(), $b);

            Audit::record('core.asset.depreciation.book_opened', $book, summary: __('depreciation.audit.opened', ['asset' => $asset->label(), 'cost' => Money::show($plan['cost']), 'rule' => self::rule($plan['term'], 'bn')], 'bn'),
                meta: ['asset_id' => (string) $asset->getKey(), 'way' => $plan['way'], 'cost_paisa' => $plan['cost'], 'opening_paisa' => $plan['opening'], 'not_price' => (bool) ($data['not_price'] ?? false)] + self::terms($plan['term']), business: $b);

            return $book->setRelation('asset', $asset);
        });
    }

    /**
     * Another rule from now on: from the day after the last posted period.
     * When that day lies in a closed year, from the first open day; what was
     * lost in between is brought in against 3030 (typed or worked out).
     *
     * @param  array{method: string, rate_bp?: ?int, life_months?: ?int, residual_paisa?: int, opening_paisa?: ?int, note?: ?string}  $data
     * @return array{term: DepreciationTerm, older: int, closed: bool}
     *
     * @throws DepreciationException
     */
    public static function changed(Business $business, AssetBook $book, array $data): array
    {
        if (! $book->isActive()) {
            throw new DepreciationException('not_active');
        }

        $there = self::ledger($book);
        $now = $book->term();

        if ($there['cost'] <= 0) {
            throw new DepreciationException('no_cost');
        }

        $from = DepreciationSettings::dayAfter(Runs::doneThrough($book));
        $lock = DepreciationSettings::lockDate($business);
        $closed = $lock !== null && $from <= $lock;
        $older = 0;

        if ($closed) {
            $older = $data['opening_paisa'] ?? max(0, Wear::upTo($now, $lock, $business) - $there['lost']);
            $from = DepreciationSettings::dayAfter($lock);
        }

        $term = self::term($book->asset, $data, $there['cost'], $now->used_from->toDateString(), $from);
        $term->opening_paisa = $there['lost'] + $older;

        if ($older < 0 || $term->opening_paisa > Wear::most($term)) {
            throw new DepreciationException('residual_more', ['amount' => Money::show(max(0, $there['cost'] - $there['lost'] - $older))], 'residual');
        }

        return ['term' => $term, 'older' => $older, 'closed' => $closed];
    }

    /** @param array<string, mixed> $data as changed() @throws DepreciationException */
    public static function change(Business $business, AssetBook $book, array $data, ?string $userId): DepreciationTerm
    {
        return DB::transaction(function () use ($business, $book, $data, $userId) {
            $b = self::lock($business);
            $book = self::fresh($b, $book);
            $old = $book->term();
            ['term' => $term, 'older' => $older] = self::changed($b, $book, $data);

            if (self::terms($term) + ['cost' => $term->cost_paisa] === self::terms($old) + ['cost' => $old->cost_paisa] && $older === 0) {
                return $old;
            }

            self::save($term, $book, (int) $book->terms->max('version') + 1, $data['note'] ?? null, $userId);

            if ($older > 0) {
                $voucher = self::write($b, $book->asset, $term->effective_on->toDateString(), [
                    ['side' => 'credit', 'paisa' => $older, 'asset' => true, 'code' => DepreciationSettings::ACCUMULATED],
                    ['side' => 'debit', 'paisa' => $older, 'asset' => false, 'code' => DepreciationSettings::OPENING],
                ], $older, 0, (string) $book->getKey(), $userId);
                $term->forceFill(['voucher_id' => $voucher->getKey()])->save();
            }

            Audit::record('core.asset.depreciation.rule_changed', $book, summary: __('depreciation.audit.changed', ['asset' => $book->asset->label(), 'rule' => self::rule($term, 'bn'), 'date' => Display::date($term->effective_on)], 'bn'),
                changes: Audit::compare(self::terms($old), self::terms($term)), meta: ['asset_id' => (string) $book->asset_id, 'older_paisa' => $older], business: $b);

            return $term;
        });
    }

    /** Back to the rule before, while nothing was posted by this one. @throws DepreciationException */
    public static function dropTerm(Business $business, AssetBook $book, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($business, $book, $reason, $userId) {
            $b = self::lock($business);
            $book = self::fresh($b, $book);
            $term = $book->term();

            if (! self::mayDrop($book)) {
                throw new DepreciationException('no_rule_before');
            }

            if ($term->voucher_id !== null) {
                // DepreciationKeeper drops the rule with its voucher.
                Vouchers::reverse(Voucher::withoutGlobalScope('business')->findOrFail($term->voucher_id), $reason, $userId);
            } else {
                $term->forceFill(['dropped_at' => now()])->save();
            }

            Audit::record('core.asset.depreciation.rule_dropped', $book, summary: __('depreciation.audit.dropped', ['asset' => $book->asset->label()], 'bn'), meta: ['asset_id' => (string) $book->asset_id, 'reason' => $reason, 'version' => $term->version], business: $b);
        });
    }

    public static function mayDrop(AssetBook $book): bool
    {
        $term = $book->term();

        return $book->isActive() && $book->terms->whereNull('dropped_at')->count() > 1 && ! $book->lines()->where('term_id', $term->getKey())->exists();
    }

    /** Takes the asset out of these books again, while nothing was posted for it. @throws DepreciationException */
    public static function cancel(Business $business, AssetBook $book, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($business, $book, $reason, $userId) {
            $b = self::lock($business);
            $book = self::fresh($b, $book);

            if (! $book->isActive() || $book->lines()->exists()) {
                throw new DepreciationException($book->isActive() ? 'posted_already' : 'not_active');
            }
            if ($book->terms->whereNull('dropped_at')->contains(fn (DepreciationTerm $t) => $t->voucher_id !== null)) {
                throw new DepreciationException('rule_first');
            }

            if ($book->voucher_id !== null) {
                // DepreciationKeeper marks the row with its voucher.
                Vouchers::reverse(Voucher::withoutGlobalScope('business')->findOrFail($book->voucher_id), $reason, $userId);
            } else {
                self::close($book);
            }
        });
    }

    /** The row goes out of use; the ledger is somebody else's work. */
    public static function close(AssetBook $book): void
    {
        $book->forceFill(['state' => AssetBook::CANCELLED, 'cancelled_at' => now()])->save();
        Audit::record('core.asset.depreciation.book_closed', $book, summary: __('depreciation.audit.closed', ['asset' => $book->asset->label()], 'bn'), meta: ['asset_id' => (string) $book->asset_id], business: Business::query()->find($book->business_id));
    }

    /** @return array{cost: int, by: array<string, int>, lost: int} */
    public static function ledger(AssetBook $book): array
    {
        return BookLedger::of((string) $book->business_id, [(string) $book->asset_id])[(string) $book->asset_id];
    }

    public static function fresh(Business $business, AssetBook $book): AssetBook
    {
        return AssetBook::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($book->getKey())->with(['terms', 'asset'])->lockForUpdate()->firstOrFail();
    }

    /** "সমান ভাগে, বছরে ১০%, শেষে থাকবে ৳২০,০০০.০০" */
    public static function rule(DepreciationTerm $term, ?string $locale = null): string
    {
        $how = $term->life_months !== null ? __('depreciation.rule.life', ['years' => self::years($term->life_months)], $locale) : ($term->rate_bp !== null ? __('depreciation.rule.rate', ['rate' => self::rate($term->rate_bp)], $locale) : null);

        return implode(', ', array_filter([__('depreciation.methods.'.$term->method, [], $locale), $how, $term->residual_paisa > 0 ? __('depreciation.rule.residual', ['amount' => Money::show($term->residual_paisa)], $locale) : null]));
    }

    /** 1000 to "১০", 1250 to "১২.৫". */
    public static function rate(int $bp): string
    {
        return Display::digits(rtrim(rtrim(sprintf('%d.%02d', intdiv($bp, 100), $bp % 100), '0'), '.'));
    }

    /** 30 months to "২ বছর ৬ মাস". */
    public static function years(int $months): string
    {
        return implode(' ', array_filter([$months >= 12 ? trans_choice('depreciation.rule.years', intdiv($months, 12), ['count' => Display::number(intdiv($months, 12))]) : null,
            $months % 12 !== 0 ? trans_choice('depreciation.rule.months', $months % 12, ['count' => Display::number($months % 12)]) : null]));
    }

    /** May this asset be put in the books at all? @throws DepreciationException */
    public static function mayStand(Business $business, Asset $asset): void
    {
        $reason = match (true) {
            in_array($asset->asset_type, (array) DepreciationSettings::get('not_types'), true) => 'animals',
            ! $asset->isOwn() => 'not_own',
            ! $asset->isActive() => 'not_there_any_more',
            AssetBook::query()->withoutGlobalScope('business')->where('asset_id', $asset->getKey())->where('state', '!=', AssetBook::CANCELLED)->exists() => 'already',
            default => null,
        };

        if ($reason !== null) {
            throw new DepreciationException($reason, ['name' => $asset->name], 'asset');
        }
    }

    // ------------------------------------------------------------------ inside

    /** Its price went out as a cost already: then it would count twice. */
    private static function notBoughtAsExpense(string $businessId, Asset $asset, int $cost, bool $notPrice): void
    {
        if (! $notPrice && ($found = BookLedger::priceAsExpense($businessId, (string) $asset->getKey(), $cost)) !== null) {
            throw new DepreciationException('was_expense', ['number' => $found->number, 'date' => self::day($found->day), 'amount' => Money::show($found->paisa)], 'not_price');
        }
    }

    private static function term(Asset $asset, array $data, int $cost, string $used, string $from): DepreciationTerm
    {
        $method = $data['method'];
        $never = in_array($asset->asset_type, (array) DepreciationSettings::get('never_types'), true);

        if (! in_array($method, DepreciationTerm::METHODS, true) || ($never && $method !== DepreciationTerm::NONE)) {
            throw new DepreciationException($never ? 'land' : 'method', [], 'method');
        }

        $rate = $method === DepreciationTerm::NONE ? null : ($data['rate_bp'] ?? null);
        $life = $method === DepreciationTerm::STRAIGHT ? ($data['life_months'] ?? null) : null;
        $residual = $method === DepreciationTerm::NONE ? 0 : (int) ($data['residual_paisa'] ?? 0);

        if ($method !== DepreciationTerm::NONE) {
            if (($rate === null) === ($life === null) || ($rate !== null && ($rate < 1 || $rate > 10000)) || ($life !== null && ($life < 1 || $life > 12 * (int) DepreciationSettings::get('years_max')))) {
                throw new DepreciationException($method === DepreciationTerm::REDUCING ? 'rate' : 'rate_or_life', [], 'rate');
            }
            if ($residual < 0 || $residual >= $cost) {
                throw new DepreciationException('residual', [], 'residual');
            }
        }

        $term = new DepreciationTerm;

        return $term->forceFill(['method' => $method, 'rate_bp' => $rate, 'life_months' => $life, 'residual_paisa' => $residual, 'cost_paisa' => $cost, 'opening_paisa' => 0, 'used_from' => $used, 'effective_on' => $from]);
    }

    /** What it had lost before the rule begins: typed, or by the same rule from the first day. @return array{0: int, 1: bool} */
    private static function opening(Business $business, DepreciationTerm $term, ?int $typed): array
    {
        if (! $term->wears() || $term->used_from->toDateString() >= $term->effective_on->toDateString()) {
            return [0, false];
        }

        if ($typed !== null) {
            return $typed >= 0 && $typed <= Wear::most($term) ? [$typed, false] : throw new DepreciationException('opening_more', ['amount' => Money::show(Wear::most($term))], 'opening');
        }

        $all = $term->replicate()->forceFill(['effective_on' => $term->used_from->toDateString()]);

        return [Wear::upTo($all, DepreciationSettings::dayBefore($term->effective_on->toDateString()), $business), true];
    }

    /** The fixed asset account: the chosen one, else land on its own and everything else on 1400. */
    private static function account(Business $business, Asset $asset, ?string $accountId): Account
    {
        $accounts = self::costAccounts($business);
        $wanted = $accountId ? $accounts->firstWhere('id', $accountId)
            : ($asset->isLand() ? $accounts->firstWhere('code', DepreciationSettings::get('land_account')) : null) ?? $accounts->firstWhere('code', DepreciationSettings::get('cost_account')) ?? $accounts->first();

        return $wanted ?? throw new DepreciationException('account', [], 'account_id');
    }

    /** @return Collection<int, Account> accounts the cost of assets may stand on */
    public static function costAccounts(Business $business): Collection
    {
        return Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('subtype', 'fixed_asset')->where('status', Account::ACTIVE)->whereNotIn('code', (array) DepreciationSettings::get('not_cost_accounts'))->orderBy('code')->get();
    }

    public static function money(string $businessId, ?string $accountId): Account
    {
        $account = $accountId ? Account::withoutGlobalScope('business')->where('business_id', $businessId)->where('is_payment_account', true)->where('status', Account::ACTIVE)->find($accountId) : null;

        return $account ?? throw new DepreciationException('money_account', [], 'payment_account_id');
    }

    /** @param list<array<string, mixed>> $lines as in plan() */
    private static function write(Business $business, Asset $asset, string $day, array $lines, int $about, int $due, string $bookId, ?string $userId): Voucher
    {
        return Vouchers::create($business, 'asset_cost', ['voucher_date' => $day, 'asset_id' => (string) $asset->getKey(), 'party_id' => collect($lines)->pluck('party_id')->filter()->first(), 'notes' => $asset->label(),
            'meta' => ['asset_book_id' => $bookId, 'about_paisa' => $about, 'due_paisa' => $due]], self::rows($business, $asset, $lines), $userId);
    }

    /** Lines as the voucher takes them. @param list<array<string, mixed>> $lines @return list<array<string, mixed>> */
    public static function rows(Business $business, Asset $asset, array $lines): array
    {
        return array_map(fn (array $l) => ['line_kind' => 'account', 'account_id' => $l['account_id'] ?? self::byCode($business, $l['code']), 'side' => $l['side'], 'amount_paisa' => $l['paisa'],
            'asset_id' => $l['asset'] ? (string) $asset->getKey() : null, 'party_id' => $l['party_id'] ?? null], $lines);
    }

    public static function byCode(Business $business, string $code): string
    {
        $id = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', $code)->value('id');

        return (string) ($id ?? SystemAccounts::ensure($business, $code)->getKey());
    }

    private static function save(DepreciationTerm $term, AssetBook $book, int $version, ?string $note, ?string $userId): void
    {
        $term->forceFill(['business_id' => $book->business_id, 'asset_book_id' => $book->getKey(), 'version' => $version, 'note' => blank($note) ? null : mb_substr(trim($note), 0, (int) DepreciationSettings::get('note')),
            'confirmed_by' => $userId, 'confirmed_at' => now()])->save();
    }

    /** @return array<string, mixed> */
    private static function terms(DepreciationTerm $term): array
    {
        return ['method' => $term->method, 'rate_bp' => $term->rate_bp, 'life_months' => $term->life_months, 'residual_paisa' => (int) $term->residual_paisa];
    }

    private static function day(string $day): string
    {
        return Display::date(CarbonImmutable::parse($day));
    }
}
