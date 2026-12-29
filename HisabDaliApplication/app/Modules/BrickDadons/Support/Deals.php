<?php

namespace App\Modules\BrickDadons\Support;

use App\Models\Business;
use App\Modules\BrickDadons\Models\BrickDeal;
use App\Modules\BrickDadons\Models\BrickSardar;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\WorkWages\Models\WorkWageRate;
use App\Modules\WorkWages\Support\Rates;
use App\Modules\WorkWages\Support\Steps;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageBook;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * M72.03 What was agreed with a sardar for a season: the only writer of
 * brick_deals. Taka for a thousand become a rate of WorkWages for him and
 * this work, from the first day of the season; for work that is no step of
 * the kiln ("অন্য") they stand on the paper only. Added by hand (batch 42).
 */
final class Deals
{
    /**
     * @param  array{operation_id?: string, sardar_id?: string, work?: string, rate_paisa?: ?int, people?: ?int, agreed_on: string, words?: ?string}  $data  without the key rate_paisa the rate stays as it is (who may not see wages)
     *
     * @throws DadonException season, sardar, deal_there|\App\Modules\WorkWages\Support\WageException rate_used
     */
    public static function save(Business $business, ?BrickDeal $deal, array $data, string $userId): BrickDeal
    {
        return WageBook::locked($business, Trades::BRICK, function () use ($business, $deal, $data, $userId) {
            Sardars::lock($business);
            $row = $deal === null ? new BrickDeal : self::query($business)->lockForUpdate()->findOrFail($deal->getKey());
            $new = ! $row->exists;

            if ($new) {
                $season = Seasons::ofOperation($business, $data['operation_id'] ?? null);
                $season !== null && $season->isOpen() || throw new DadonException('season', [], 'operation_id');
                $sardar = Sardars::query($business)->where('is_active', true)->with('party')->find($data['sardar_id'] ?? null) ?? throw new DadonException('sardar', [], 'sardar_id');
                self::query($business)->where('operation_id', $season->operation_id)->where('sardar_id', $sardar->getKey())->where('work', $data['work'])->exists() && throw new DadonException('deal_there', ['name' => $sardar->party?->name, 'season' => $season->name], 'work');
                $row->forceFill(['business_id' => $business->getKey(), 'operation_id' => $season->operation_id, 'sardar_id' => $sardar->getKey(), 'work' => $data['work'], 'created_by' => $userId]);
            }

            $row->load(['season', 'sardar.party']);
            $row->season?->isOpen() || throw new DadonException('season', [], 'operation_id');
            $rate = array_key_exists('rate_paisa', $data) ? $data['rate_paisa'] : $row->rate_paisa;

            if ($rate !== $row->rate_paisa) {
                $rate === null ? self::dropRate($business, $row) : self::putRate($business, $row, $rate, $userId);
            }

            $row->forceFill(['rate_paisa' => $rate, 'people' => $data['people'] ?? null, 'agreed_on' => $data['agreed_on'], 'words' => $data['words'] ?? null])->save();
            Audit::record('commerce.brick.deal.'.($new ? 'created' : 'updated'), $row, summary: __('brick_dadons.audit.deal_'.($new ? 'created' : 'updated'), ['what' => $row->auditLabel(), 'season' => $row->season->name], 'bn'), business: $business);

            return $row;
        });
    }

    /** Written by mistake. Its rate goes too, unless wages were reckoned with it. @throws \App\Modules\WorkWages\Support\WageException rate_used */
    public static function delete(BrickDeal $deal): void
    {
        $business = Business::query()->findOrFail($deal->business_id);
        WageBook::locked($business, Trades::BRICK, function () use ($business, $deal) {
            Sardars::lock($business);
            $row = self::query($business)->with(['season', 'sardar.party'])->findOrFail($deal->getKey());
            self::dropRate($business, $row);
            Audit::record('commerce.brick.deal.deleted', $row, summary: __('brick_dadons.audit.deal_deleted', ['what' => $row->auditLabel(), 'season' => $row->season?->name], 'bn'), business: $business);
            $row->delete();
        });
    }

    /** What was agreed with one sardar for a season, in the order of the work. @return Collection<int, BrickDeal> */
    public static function of(Business $business, string $operationId, BrickSardar $sardar): Collection
    {
        return self::query($business)->where('operation_id', $operationId)->where('sardar_id', $sardar->getKey())->with('season')->get()->sortBy(fn (BrickDeal $d) => array_search($d->work, BrickSardar::WORKS, true))->values();
    }

    /** The season begins on another day than before: the rates that were agreed for it begin with it. Called by Seasons, which holds the wages and the season. */
    public static function follow(BrickSeason $season, string $was): void
    {
        $day = $season->starts_on->toDateString();

        if ($day === $was) {
            return;
        }

        $business = Business::query()->findOrFail($season->business_id);

        foreach (self::query($business)->where('operation_id', $season->operation_id)->with('sardar')->orderBy('id')->get() as $deal) {
            $rate = self::rateOf($business, $deal, $was);
            $rate === null || Rates::move($rate, $day);
        }
    }

    /** @return Builder<BrickDeal> */
    public static function query(Business $business): Builder
    {
        return BrickDeal::query()->withoutGlobalScope('business')->where('brick_deals.business_id', $business->getKey());
    }

    private static function putRate(Business $business, BrickDeal $deal, int $paisa, string $userId): void
    {
        if (in_array($deal->work, Steps::BRICK, true)) {
            Rates::put($business, Trades::BRICK, ['party_id' => (string) $deal->sardar->party_id, 'step' => $deal->work, 'basis' => WorkWageRate::PIECE, 'per_qty' => (string) BrickDeal::PER, 'rate_paisa' => $paisa, 'starts_on' => $deal->season->starts_on->toDateString(), 'contract' => true], $userId);
        }
    }

    private static function dropRate(Business $business, BrickDeal $deal): void
    {
        $rate = $deal->season === null ? null : self::rateOf($business, $deal, $deal->season->starts_on->toDateString());
        $rate === null || Rates::delete($rate);
    }

    /** The rate this agreement put down, as long as it is still the same. */
    private static function rateOf(Business $business, BrickDeal $deal, string $from): ?WorkWageRate
    {
        return $deal->rate_paisa === null || ! in_array($deal->work, Steps::BRICK, true) ? null
            : Rates::query($business, Trades::BRICK)->where('party_id', $deal->sardar->party_id)->where('step', $deal->work)->whereNull('item_id')->where('basis', WorkWageRate::PIECE)->where('starts_on', $from)->where('rate_paisa', $deal->rate_paisa)->first();
    }
}
