<?php

namespace App\Modules\Depreciation\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\Depreciation\Models\AssetBook;
use App\Modules\Depreciation\Models\AssetDisposal;
use App\Modules\Depreciation\Models\DepreciationLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M33.05 An asset of the books is sold, given up or lost: its depreciation
 * up to that day, then its cost and all it had lost go out, and the
 * difference to the price is a gain (4980) or a loss (5975). Its state in
 * the register changes with it (AssetRegister), and both are taken back
 * together. Periods that were over before the day are posted first, so that
 * each year has its own cost. The only writer of asset_disposals (with
 * DepreciationKeeper). Added by hand (batch 25).
 */
final class Disposals
{
    /**
     * What selling or giving up on a day would do; writes nothing.
     *
     * @param  array{kind: string, gone_on: string, price_paisa: int, received_paisa: int, party_id?: ?string}  $data
     * @return array{from: string, last: int, cost: int, by: array<string, int>, lost: int, left: int, gain: int, due: int}
     *                                                                                                                      last = depreciation of the last days; lost = all it had lost with them; left = value in the books
     *
     * @throws DepreciationException
     */
    public static function plan(Business $business, AssetBook $book, array $data): array
    {
        $day = $data['gone_on'];
        $lock = DepreciationSettings::lockDate($business);
        $there = Books::ledger($book);
        $term = $book->term();
        $done = Runs::doneThrough($book);

        if (! $book->isActive()) {
            throw new DepreciationException('not_active');
        }
        if ($day > DepreciationSettings::today() || $day < $book->bought_on->toDateString()) {
            throw new DepreciationException('gone_on', [], 'gone_on');
        }
        if ($lock !== null && $day <= $lock) {
            throw new DepreciationException('locked', ['date' => Display::date(CarbonImmutable::parse($lock))], 'gone_on');
        }
        if ($there['cost'] <= 0) {
            throw new DepreciationException('no_cost');
        }
        if ($book->lines->isNotEmpty() && $day < $done) {
            throw new DepreciationException('gone_before', ['date' => Display::date(CarbonImmutable::parse($done))], 'gone_on');
        }

        // Nothing goes out before the day it came in.
        if ($day < ($in = (string) BookLedger::lastDay((string) $business->getKey(), (string) $book->asset_id))) {
            throw new DepreciationException('gone_before_cost', ['date' => Display::date(CarbonImmutable::parse($in))], 'gone_on');
        }

        $last = 0;

        if ($term->wears()) {
            if ($there['cost'] !== $term->cost_paisa) {
                throw new DepreciationException('cost_changed');
            }

            $waiting = Runs::waiting($business, DepreciationSettings::dayBefore($day), $book);

            if ($waiting['closed'] !== []) {
                throw new DepreciationException('closed_first');
            }
            if ($waiting['periods'] !== []) {
                $p = $waiting['periods'][0];

                throw new DepreciationException('post_first', ['period' => Runs::label($p['kind'], $p['starts_on'], $p['ends_on'])]);
            }

            $last = max(0, Wear::upTo($term, $day, $business) - $there['lost']);
        }

        [$price, $received] = $data['kind'] === AssetDisposal::SOLD ? [$data['price_paisa'], $data['received_paisa']] : [0, 0];

        if ($data['kind'] === AssetDisposal::SOLD && $price <= 0) {
            throw new DepreciationException('price', [], 'price');
        }
        if ($received < 0 || $received > $price) {
            throw new DepreciationException('received_more', [], 'received');
        }
        if ($received < $price && empty($data['party_id'])) {
            throw new DepreciationException('buyer', [], 'party_id');
        }

        $lost = $there['lost'] + $last;

        return ['from' => DepreciationSettings::dayAfter($done), 'last' => $last, 'cost' => $there['cost'], 'by' => $there['by'], 'lost' => $lost, 'left' => $there['cost'] - $lost, 'gain' => $price - ($there['cost'] - $lost), 'due' => $price - $received];
    }

    /**
     * @param  array{kind: string, gone_on: string, price_paisa: int, received_paisa: int, payment_account_id?: ?string, party_id?: ?string, reason?: ?string, form_key: string}  $data
     *
     * @throws DepreciationException|AssetRuleException
     */
    public static function write(Business $business, AssetBook $book, array $data, ?string $userId): AssetDisposal
    {
        if (! in_array($data['kind'], AssetDisposal::KINDS, true) || ! Str::isUuid($data['form_key'])) {
            throw new DepreciationException('form');
        }

        return DB::transaction(function () use ($business, $book, $data, $userId) {
            $b = Books::lock($business);
            $id = (string) $b->getKey();
            $before = AssetDisposal::query()->withoutGlobalScope('business')->where('business_id', $id)->where('form_key', strtolower($data['form_key']))->first();

            if ($before !== null) {
                return $before;
            }

            $book = Books::fresh($b, $book);
            $asset = Asset::withoutGlobalScope('business')->whereKey($book->asset_id)->lockForUpdate()->firstOrFail();
            $plan = self::plan($b, $book, $data);
            $sold = $data['kind'] === AssetDisposal::SOLD;
            $received = $sold ? $data['received_paisa'] : 0;
            $reason = blank($data['reason'] ?? null) ? __('depreciation.kinds.'.$data['kind']) : trim((string) $data['reason']);

            $gone = new AssetDisposal;
            $gone->forceFill(['business_id' => $id, 'asset_book_id' => $book->getKey(), 'asset_id' => $asset->getKey(), 'kind' => $data['kind'], 'gone_on' => $data['gone_on'], 'price_paisa' => $sold ? $data['price_paisa'] : 0,
                'received_paisa' => $received, 'party_id' => $sold && ! blank($data['party_id'] ?? null) ? $data['party_id'] : null, 'cost_paisa' => $plan['cost'], 'depreciation_paisa' => $plan['lost'], 'gain_paisa' => $plan['gain'],
                'reason' => mb_substr($reason, 0, 200), 'form_key' => strtolower($data['form_key']), 'created_by' => $userId])->save();

            $voucher = Vouchers::create($b, 'asset_disposal', ['voucher_date' => $data['gone_on'], 'asset_id' => (string) $asset->getKey(), 'party_id' => $gone->party_id, 'notes' => mb_substr($asset->label().': '.$reason, 0, 200),
                'meta' => ['disposal_id' => (string) $gone->getKey(), 'about_paisa' => $gone->price_paisa, 'due_paisa' => $plan['due']]],
                Books::rows($b, $asset, self::lines($id, $plan, $received, $data['payment_account_id'] ?? null, $gone->party_id === null ? null : (string) $gone->party_id)), $userId);
            $gone->forceFill(['voucher_id' => $voucher->getKey()])->save();

            if ($plan['last'] > 0) {
                (new DepreciationLine)->forceFill(['business_id' => $id, 'disposal_id' => $gone->getKey(), 'asset_book_id' => $book->getKey(), 'asset_id' => $asset->getKey(), 'term_id' => $book->term()->getKey(),
                    'from_on' => $plan['from'], 'to_on' => $data['gone_on'], 'amount_paisa' => $plan['last']])->save();
            }

            // First the books, then the register: AssetGuard lets an asset go only when the books are done with it.
            $book->forceFill(['state' => AssetBook::GONE])->save();
            AssetRegister::changeStatus($asset, $sold ? Asset::SOLD : Asset::RETIRED, mb_substr($reason, 0, 200), $data['gone_on']);

            Audit::record('core.asset.depreciation.gone', $gone, summary: __('depreciation.audit.gone', ['asset' => $asset->label(), 'kind' => __('depreciation.kinds.'.$data['kind'], [], 'bn'), 'left' => Money::show($plan['left'])], 'bn'),
                meta: ['asset_id' => (string) $asset->getKey(), 'price_paisa' => $gone->price_paisa, 'left_paisa' => $plan['left'], 'gain_paisa' => $plan['gain']], business: $b);

            return $gone->setRelation('voucher', $voucher)->setRelation('asset', $asset);
        });
    }

    /** Takes it back: the voucher, and with it (DepreciationKeeper) the row, the last depreciation and the state in the register. */
    public static function undo(AssetDisposal $gone, string $reason, ?string $userId): void
    {
        Vouchers::reverse(Voucher::withoutGlobalScope('business')->findOrFail($gone->voucher_id), $reason, $userId);
    }

    /** @param array<string, mixed> $plan @return list<array<string, mixed>> */
    private static function lines(string $businessId, array $plan, int $received, ?string $money, ?string $partyId): array
    {
        $line = fn (string $side, int $paisa, array $on, ?string $party = null) => ['side' => $side, 'paisa' => $paisa, 'asset' => true, 'party_id' => $party] + $on;

        return array_values(array_filter([
            $line('debit', $plan['last'], ['code' => DepreciationSettings::EXPENSE]),
            $line('credit', $plan['last'], ['code' => DepreciationSettings::ACCUMULATED]),
            $line('debit', $plan['lost'], ['code' => DepreciationSettings::ACCUMULATED]),
            $received > 0 ? ['asset' => false] + $line('debit', $received, ['account_id' => (string) Books::money($businessId, $money)->getKey()]) : null,
            $line('debit', $plan['due'], ['code' => DepreciationSettings::RECEIVABLE], $partyId),
            $line('debit', max(0, -$plan['gain']), ['code' => DepreciationSettings::LOSS]),
            ...array_map(fn (string $account, int $paisa) => $line($paisa > 0 ? 'credit' : 'debit', abs($paisa), ['account_id' => $account]), array_keys($plan['by']), $plan['by']),
            $line('credit', max(0, $plan['gain']), ['code' => DepreciationSettings::GAIN]),
        ], fn (?array $l) => $l !== null && $l['paisa'] > 0));
    }
}
