<?php

namespace App\Modules\PriceChanges\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\PriceChanges\Models\PriceChange;
use App\Modules\PriceChanges\Models\PriceChangeLine;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M64.04 One price change, and the prices of companies or of one good over time, on paper and in Excel. Buying prices only with the right to see them. Added by hand (batch 39). */
final class ChangeReport
{
    public const KEY = 'commerce.hardware.price_changes';

    /** @param Collection<int, PriceChangeLine> $lines with change.party, item, unit @param array<string, string> $filters */
    public static function lines(Business $b, User $user, ReportPeriod $p, Collection $lines, bool $costs, array $filters, string $format): Response
    {
        $keys = ['day', 'company', 'words', 'item', 'unit', ...($costs ? ['old_buy', 'new_buy'] : []), 'old_sell', 'new_sell'];
        $money = fn (?int $n) => $n === null ? '' : Fmt::money($n);
        $rows = $lines->map(fn (PriceChangeLine $l) => ['day' => Fmt::date($l->change->holds_from->toDateString()), 'company' => $l->change->company(), 'words' => (string) $l->change->words, 'item' => (string) $l->item?->name, 'unit' => $l->unitWord(),
            'old_buy' => $money($l->old_buy_paisa), 'new_buy' => $money($l->new_buy_paisa), 'old_sell' => $money($l->old_sell_paisa), 'new_sell' => $money($l->new_sell_paisa)])->all();
        $sums = ['old_buy', 'new_buy', 'old_sell', 'new_sell'];

        return ReportExport::respond($b, $user, ReportRegistry::find(self::KEY), $p, array_map(fn (string $k) => ['key' => $k, 'label' => __('price_changes.columns.'.$k), 'money' => in_array($k, $sums, true), 'align' => in_array($k, $sums, true) ? 'right' : 'left'], $keys), $rows, null, $format, true, $filters);
    }

    public static function one(Business $b, User $user, PriceChange $row, bool $costs, string $format): Response
    {
        $day = $row->holds_from->toDateString();

        return self::lines($b, $user, ReportPeriod::make('custom', $day, $day), $row->lines->each(fn (PriceChangeLine $l) => $l->setRelation('change', $row)), $costs, [(string) __('price_changes.columns.company') => $row->company(), (string) __('price_changes.fields.state') => (string) __('price_changes.options.state.'.$row->state)], $format);
    }
}
