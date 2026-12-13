<?php

namespace App\Modules\CoreReports\Support;

use App\Modules\Receivables\Support\DuesBook;
use App\Modules\Receivables\Support\ReceivablesSettings;
use Illuminate\Http\Request;

/**
 * M23.02 the "বাকি" tab = RPT-04 of M13.04 exactly (FR-M23.02-12): the
 * same rows, filters, ageing and totals as the dues page, read from
 * Receivables' DuesBook. This adds only the tab, its export and the
 * report frame. Added by hand. Read only.
 */
final class DuesReport
{
    public static function filters(Request $r): array
    {
        $groups = array_keys(ReceivablesSettings::groups());
        $q = is_string($r->query('q')) ? mb_substr(trim($r->query('q')), 0, (int) ReceivablesSettings::get('q_max')) : '';

        return [
            'group' => in_array($r->query('group'), $groups, true) ? $r->query('group') : 'all',
            'side' => in_array($r->query('side'), [DuesBook::RECEIVE, DuesBook::PAY], true) ? $r->query('side') : null,
            'bucket' => in_array($r->query('bucket'), DuesBook::BUCKETS, true) ? $r->query('bucket') : null,
            'q' => $q,
            'sort' => in_array($r->query('sort'), (array) ReceivablesSettings::get('sorts'), true) ? $r->query('sort') : (string) ReceivablesSettings::get('default_sort'),
        ];
    }

    /** @return array{rows: list<array>, totals: array} */
    public static function build(string $businessId, string $asOf, array $f): array
    {
        return DuesBook::filter(DuesBook::rows($businessId, $asOf), $f);
    }

    public static function columns(): array
    {
        $c = fn (string $key, string $align = 'left') => ['key' => $key, 'label' => __('core_reports.dues.cols.'.$key), 'money' => false, 'align' => $align];

        return [$c('party'), $c('group'), $c('side'), $c('amount', 'right'), $c('b0_30', 'right'), $c('b31_90', 'right'), $c('b91_plus', 'right'), $c('oldest')];
    }

    public static function present(array $rows, string $asOf): array
    {
        return array_map(fn (array $r) => [
            'party' => $r['party_name'].($r['party_archived'] ? ' ('.__('dues.archived_party').')' : '').($r['account_label'] ? ' · '.$r['account_label'] : ''),
            'group' => __('dues.groups.'.$r['group']),
            'side' => __('dues.sides.'.$r['side']).($r['advance'] ? ' · '.__('core_reports.dues.advance') : ''),
            'amount' => Fmt::money($r['amount']),
            'b0_30' => Fmt::money($r['buckets']['0_30']),
            'b31_90' => Fmt::money($r['buckets']['31_90']),
            'b91_plus' => Fmt::money($r['buckets']['91_plus']),
            'oldest' => $r['opening'] && $r['oldest'] === null ? __('dues.opening_tag') : Fmt::date($r['oldest']),
            // A row opens the party's open items (M13.04).
            'url' => ! empty($r['party_id']) ? route('panel.dues.show', ['party' => $r['party_id'], 'as_of' => $asOf]) : null,
        ], $rows);
    }

    /** Two total rows, পাবো and দেবো, over the whole filter. */
    public static function presentTotals(array $totals): array
    {
        $out = [];

        foreach ([DuesBook::RECEIVE, DuesBook::PAY] as $side) {
            $t = $totals[$side];
            $out[$side] = [
                'party' => __('core_reports.dues.total_side', ['side' => __('dues.sides.'.$side), 'n' => Fmt::count($t['parties'])]),
                'amount' => Fmt::money($t['amount']),
                'b0_30' => Fmt::money($t['buckets']['0_30']),
                'b31_90' => Fmt::money($t['buckets']['31_90']),
                'b91_plus' => Fmt::money($t['buckets']['91_plus']),
            ];
        }

        return $out;
    }

    public static function filterWords(array $f, string $asOf): array
    {
        $words = [__('core_reports.filters.as_of') => Fmt::date($asOf), __('core_reports.filters.dues_group') => __('dues.groups.'.$f['group'])];

        if ($f['side']) {
            $words[__('core_reports.filters.side')] = __('dues.sides.'.$f['side']);
        }
        if ($f['bucket']) {
            $words[__('core_reports.filters.bucket')] = __('dues.buckets.'.$f['bucket']);
        }
        if ($f['q'] !== '') {
            $words[__('core_reports.filters.q')] = $f['q'];
        }

        return $words;
    }
}
