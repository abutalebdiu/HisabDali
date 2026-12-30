<?php

namespace App\Modules\Budgets\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\JournalEntry;
use App\Modules\Budgets\Models\Budget;
use App\Modules\Budgets\Models\BudgetAlert;
use App\Modules\Home\Support\Home;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Throwable;

/**
 * M23.07 "80 percent of the budget is spent." Added by hand (batch 23).
 *
 * One notice for each line, month and level (first, second), in the app only,
 * never an SMS. Who jumps over both levels at once hears the second only.
 * When the sum is changed so that a level is no longer reached, that level
 * can be told again: it is then about the new sum.
 *
 * Found in two ways:
 *  - at once: every entry of the ledger, from whatever page, phone or import,
 *    is a JournalEntry; watch() notes the business and the month, and the
 *    look itself comes after the entry is saved for good AND after the
 *    answer has gone to the person (Laravel's defer), once for a request
 *    however many entries it made. Posting is not touched, and a fault here
 *    is only written into the log.
 *  - in the evening (run(), routes/console.php), for what slipped through.
 */
final class Alerts
{
    /** AppServiceProvider: look at the budget after each entry. */
    public static function watch(): void
    {
        // It only listens; Posting alone writes the ledger.
        Event::listen('eloquent.created: '.JournalEntry::class, function (JournalEntry $entry) {
            if ($entry->entry_kind === JournalEntry::REVERSAL) {
                return; // it only takes cost away
            }

            $day = $entry->written_on ?? $entry->entry_date;
            $month = $day === null ? null : CarbonImmutable::parse($day)->format('Y-m');
            $business = (string) $entry->business_id;

            if ($month === null || ! in_array($month, self::months(), true)) {
                return;
            }

            // Forgotten when the entry is rolled back; the same name twice in a request is one look.
            DB::afterCommit(fn () => defer(fn () => self::look($business, $month), 'budget-look:'.$business.':'.$month)->always());
        });
    }

    /** Months that can still warn: this one, and the last one in the first days of a new month. @return list<string> */
    public static function months(): array
    {
        $now = Months::now();

        return Months::today()->day <= (int) BudgetSettings::get('late_days') ? [$now, Months::add($now, -1)] : [$now];
    }

    /** The evening. @return int notices */
    public static function run(): int
    {
        $told = 0;

        foreach (self::months() as $month) {
            Business::query()->whereNotIn('status', ['suspended', 'closed'])
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('budgets')->whereColumn('budgets.business_id', 'businesses.id')->where('budgets.month', Months::first($month)))
                ->orderBy('id')->chunkById(100, function ($businesses) use (&$told, $month) {
                    foreach ($businesses as $business) {
                        $told += self::quietly(fn () => self::check($business, $month));
                    }
                });
        }

        return $told;
    }

    /** After an entry: nothing more than one small question for a business without a budget. */
    public static function look(string $businessId, string $month): int
    {
        return self::quietly(function () use ($businessId, $month) {
            if (! Sheet::exists($businessId, $month) || ($business = Business::query()->find($businessId)) === null) {
                return 0;
            }

            return self::check($business, $month);
        });
    }

    /** Tell every line of the month that reached a level nobody was told of. @return int notices */
    public static function check(Business $business, string $month): int
    {
        $set = BudgetSettings::of($business);

        if ($set['notice'] !== 1 || in_array($business->status, ['suspended', 'closed'], true) || ! in_array($month, self::months(), true)) {
            return 0;
        }

        $id = (string) $business->getKey();
        $lines = Budget::withoutGlobalScope('business')->where('business_id', $id)->where('month', Months::first($month))->toBase()->get(['asset_id', 'account_id', 'amount_paisa']);

        if ($lines->isEmpty()) {
            return 0;
        }

        $headings = Headings::of($id);
        $used = self::used($id, $month, $headings, $lines->pluck('asset_id')->filter()->unique()->values()->all(), $lines->contains(fn ($l) => $l->asset_id === null));
        $before = self::rows($id, $month)->toBase()->get(['asset_id', 'account_id', 'level'])->mapWithKeys(fn ($a) => [$a->asset_id.'|'.$a->account_id.'|'.$a->level => true])->all();
        $told = 0;

        foreach ($lines as $l) {
            $paisa = $used[(string) $l->asset_id][(string) $l->account_id] ?? 0;
            $level = Sheet::state($paisa, (int) $l->amount_paisa, $set);
            $key = $l->asset_id.'|'.$l->account_id.'|';

            if ($level === 'ok' || isset($before[$key.$level]) || ($level === BudgetAlert::FIRST && isset($before[$key.BudgetAlert::SECOND])) || ($l->account_id !== null && ! $headings->has((string) $l->account_id))) {
                continue;
            }

            $told += self::tell($business, $month, $headings, $l->asset_id, $l->account_id, $level, (int) $l->amount_paisa, $paisa);
        }

        return $told;
    }

    /** After the sums of a month were changed: levels that are not reached any more may be told again. */
    public static function again(Business $business, string $month, ?string $assetId, Headings $headings): void
    {
        $id = (string) $business->getKey();
        $alerts = self::rows($id, $month)->where('asset_id', $assetId)->get();

        if ($alerts->isEmpty()) {
            return;
        }

        $set = BudgetSettings::of($business);
        $lines = Budgets::lines($id, $month, $assetId);
        $used = self::used($id, $month, $headings, $assetId === null ? [] : [$assetId], $assetId === null);

        foreach ($alerts as $alert) {
            $limit = $lines[$alert->account_id ?? Budgets::WHOLE] ?? null;

            // A line that was taken away keeps its mark, so that putting it back tells nothing twice.
            if ($limit !== null && Sheet::percent($used[(string) $assetId][(string) $alert->account_id] ?? 0, $limit) < $set[$alert->level]) {
                $alert->delete();
            }
        }
    }

    // ------------------------------------------------------------------ inside

    /**
     * What was spent, as asset ('' = the whole business) => heading ('' = everything) => paisa.
     *
     * @param  list<string>  $assets
     * @return array<string, array<string, int>>
     */
    private static function used(string $businessId, string $month, Headings $headings, array $assets, bool $whole): array
    {
        $own = $assets === [] ? [] : Spending::byAsset($businessId, $month, $headings->ids(), $assets);

        if ($whole) {
            $own[''] = Spending::paisa(Spending::monthly($businessId, Months::first($month), Months::last($month), $headings->ids())[$month] ?? []);
        }

        return array_map(fn (array $one) => ['' => array_sum($one)] + $headings->rolled($one), $own);
    }

    private static function tell(Business $business, string $month, Headings $headings, ?string $assetId, ?string $accountId, string $level, int $limit, int $used): int
    {
        return DB::transaction(function () use ($business, $month, $headings, $assetId, $accountId, $level, $limit, $used) {
            $id = (string) Str::uuid7();
            $percent = Sheet::percent($used, $limit);

            // Two people at once: the unique index lets one of them through.
            $mine = DB::table('budget_alerts')->insertOrIgnore([
                'id' => $id, 'business_id' => $business->getKey(), 'month' => Months::first($month), 'asset_id' => $assetId, 'account_id' => $accountId,
                'level' => $level, 'percent' => $percent, 'amount_paisa' => $limit, 'used_paisa' => max(0, $used), 'told_at' => now(),
            ]);

            if ($mine === 0) {
                return 0;
            }

            $asset = $assetId === null ? null : Asset::withoutGlobalScope('business')->find($assetId)?->label();

            Notify::send($business, null, 'budget.over', self::words($month, $headings, $accountId, $asset, $percent, $limit, $used, Home::isPrivate($business)) + [
                '_dedupe' => $id,
                // Several headings on one day are several lines in the app, but one push.
                '_push_dedupe' => $business->getKey().':budget:'.Months::today()->toDateString(),
            ], route('panel.budgets.index', array_filter(['month' => $month, 'asset' => $assetId]), absolute: false));

            return 1;
        });
    }

    /** @return array{title: array<string, string>, body: array<string, string>} */
    private static function words(string $month, Headings $headings, ?string $accountId, ?string $asset, int $percent, int $limit, int $used, bool $home): array
    {
        $texts = [];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $name = $headings->name($accountId).($asset === null ? '' : ' ('.$asset.')');
                // Batch 51: in a home the notice does not say which budget; the page behind it does.
                $texts['title'][$locale] = $home ? __($used > $limit ? 'budgets.notice.home_title_over' : 'budgets.notice.home_title') : __($used > $limit ? 'budgets.notice.title_over' : 'budgets.notice.title', ['name' => $name, 'percent' => Display::number($percent)]);
                // Batch 32: how much a home spends stays in its book; the notice names no sum.
                $texts['body'][$locale] = $home ? __('budgets.notice.home', ['month' => Months::label($month)]) : __($used > $limit ? 'budgets.notice.over' : 'budgets.notice.left', [
                    'month' => Months::label($month), 'limit' => Money::show($limit), 'used' => Money::show($used), 'left' => Money::show(abs($limit - $used)),
                ]);
            }
        } finally {
            app()->setLocale($now);
        }

        return $texts;
    }

    /** @return Builder<BudgetAlert> */
    private static function rows(string $businessId, string $month): Builder
    {
        return BudgetAlert::withoutGlobalScope('business')->where('business_id', $businessId)->where('month', Months::first($month));
    }

    /** A budget must never stand in the way of anything. @param callable(): int $look */
    private static function quietly(callable $look): int
    {
        try {
            return DB::transaction($look);
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }
}
