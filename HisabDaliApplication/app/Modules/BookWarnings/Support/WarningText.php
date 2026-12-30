<?php

namespace App\Modules\BookWarnings\Support;

use App\Models\Business;
use App\Modules\BookWarnings\Models\BookWarning;
use App\Modules\BookWarnings\Models\BookWarningMute;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Vehicles\Support\Vehicles;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * M36.06 A warning in one or two plain sentences with the figures and what
 * is usual, in the language of the page, and the way to the thing itself.
 * It says what to look at again, never who did what. load() reads what a
 * whole list needs at once. Added by hand (batch 24).
 */
final class WarningText
{
    /** @param Collection<int, BookWarning> $warnings */
    public static function load(Collection $warnings): void
    {
        $list = \Illuminate\Database\Eloquent\Collection::make($warnings->all());
        $list->loadMissing(['account', 'party', 'asset', 'item.baseUnit', 'item.packUnit', 'store', 'voucher', 'otherVoucher', 'settler:id,name']);

        // The page of a driver goes by the driver, the books by the party.
        $parties = $list->where('kind', 'deposit_short')->pluck('party_id')->filter()->unique()->values();
        $drivers = $parties->isEmpty() ? collect() : Driver::withoutGlobalScope('business')->whereIn('business_id', $list->pluck('business_id')->unique())->whereIn('party_id', $parties)->pluck('id', 'party_id');
        foreach ($list as $w) {
            $w->driverId = $w->party_id === null || ! $drivers->has($w->party_id) ? null : (string) $drivers->get($w->party_id);
        }
    }

    /** What it is about: the heading, the driver, the item, the account. */
    public static function name(BookWarning $w): string
    {
        return match ($w->kind) {
            'expense_high', 'expense_twice', 'expense_late', 'cash_count', 'cash_below' => self::account($w),
            'deposit_short' => (string) $w->party?->name,
            'vehicle_low' => self::asset($w),
            'stock_value' => __('book_warnings.names.stock_value'),
            default => $w->item_id === null ? __('book_warnings.names.items', ['count' => Display::number($w->fact('count', 0))]) : (string) $w->item?->name,
        };
    }

    public static function sentence(BookWarning $w, Business $business): string
    {
        $money = fn (string $key) => Money::show((int) $w->fact($key, 0));
        $number = fn (string $key) => Display::number($w->fact($key, 0));
        $qty = fn (string $key) => $w->item === null ? '' : StockQty::text($w->item, $w->fact($key, '0'), $business);
        $amount = Money::show($w->amount_paisa);
        $name = self::name($w);
        $day = self::day($w->day->toDateString());
        $for = $w->asset_id === null ? '' : self::asset($w);
        $say = fn (string $key, array $values) => __('book_warnings.text.'.$key, $values);

        return match ($w->kind) {
            'expense_high' => $say($w->fact('own') && $for !== '' ? 'expense_high_own' : 'expense_high', ['name' => $name, 'for' => $for, 'amount' => $amount, 'day' => $day, 'usual' => $money('usual'), 'months' => $number('months'), 'entries' => $number('entries')]),
            'expense_twice' => $say('expense_twice', ['name' => $name.($w->party === null ? '' : ' ('.$w->party->name.')').($for === '' ? '' : ' ('.$for.')'), 'amount' => $amount, 'day' => $day, 'one' => Display::digits((string) $w->otherVoucher?->number), 'two' => Display::digits((string) $w->voucher?->number)]),
            'expense_late' => $say('expense_late', ['name' => $name, 'amount' => $amount, 'day' => $day, 'written' => self::day((string) $w->fact('written')), 'days' => $number('days')]),
            'deposit_short' => $say($w->fact('own') ? 'deposit_short_own' : 'deposit_short', ['name' => $name, 'window' => $number('window'), 'days' => $number('days'), 'short' => $number('short'), 'asked' => $money('asked'), 'paid' => $money('paid'), 'usual' => $money('usual'), 'amount' => $amount]),
            'vehicle_low' => $say('vehicle_low', ['name' => $name, 'window' => $number('window'), 'ran' => $number('ran'), 'average' => $money('average'), 'usual' => $money('usual'), 'others' => $number('others')]),
            'stock_below' => $w->item_id === null ? $say('stock_below_many', ['count' => $number('count')]) : $say('stock_below', ['name' => $name, 'qty' => $qty('qty'), 'store' => (string) $w->store?->name]),
            'stock_count' => $say(self::less($w, 'counted', 'book') ? 'stock_count_less' : 'stock_count_more', ['name' => $name, 'day' => $day, 'counted' => $qty('counted'), 'book' => $qty('book'), 'amount' => $amount]),
            'stock_loss' => $say((int) $w->fact('usual', 0) > 0 ? 'stock_loss' : 'stock_loss_first', ['name' => $name, 'window' => $number('window'), 'qty' => $qty('qty'), 'amount' => $amount, 'usual' => $money('usual'), 'months' => $number('months')]),
            'under_cost' => $say('under_cost', ['name' => $name, 'window' => $number('window'), 'times' => $number('times'), 'cost' => $money('cost'), 'net' => $money('net'), 'amount' => $amount]),
            'stock_value' => $say('stock_value', ['stock' => Money::signed((int) $w->fact('stock', 0)), 'ledger' => Money::signed((int) $w->fact('ledger', 0)), 'amount' => $amount]),
            'cash_count' => $say(self::less($w, 'counted', 'book') ? 'cash_count_less' : 'cash_count_more', ['name' => $name, 'day' => $day, 'counted' => $money('counted'), 'book' => Money::signed((int) $w->fact('book', 0)), 'amount' => $amount]),
            'cash_below' => $say('cash_below', ['name' => $name, 'balance' => Money::signed((int) $w->fact('balance', 0))]),
        };
    }

    /** Pages the person may open. @return list<array{url: string, label: string}> */
    public static function links(BookWarning $w): array
    {
        $out = [];
        $add = function (bool $may, string $label, string $route, mixed ...$with) use (&$out) {
            $may && $out[] = ['url' => route($route, $with), 'label' => __('book_warnings.open.'.$label)];
        };

        switch ($w->kind) {
            case 'expense_high':
            case 'expense_twice':
            case 'expense_late':
                foreach (array_filter([$w->otherVoucher, $w->voucher]) as $v) {
                    VoucherAccess::canView($v->voucher_type) && $out[] = ['url' => $v->voucher_type === 'expense' ? route('panel.expenses.show', $v->getKey()) : route('panel.vouchers.show', $v->getKey()), 'label' => __('book_warnings.open.voucher', ['number' => Display::digits((string) $v->number)])];
                }
                break;
            case 'deposit_short':
                $w->driverId === null || $add(true, 'driver', 'panel.daily_deposits.driver', $w->driverId);
                break;
            case 'vehicle_low':
                $add(Access::allows('transport.vehicle.vehicle.view'), 'vehicle', 'panel.vehicles.show', $w->asset_id);
                break;
            case 'stock_value':
                $add(Access::allows('core.report.stock.view'), 'stock_report', 'panel.reports.stock');
                break;
            case 'cash_count':
                $add(true, 'cash_count', 'panel.cash_counts.show', $w->cash_count_id);
                break;
            case 'cash_below':
                $add(true, 'account', 'panel.money_accounts.show', $w->account_id);
                break;
            default:
                if ($w->item_id === null) {
                    $out[] = ['url' => route('panel.stock.index', ['short' => 1]), 'label' => __('book_warnings.open.short')];
                    break;
                }

                if ($w->stock_entry_id !== null) {
                    $add(true, 'paper', 'panel.stock.paper', $w->stock_entry_id);
                }

                $add(true, 'item', 'panel.stock.card', $w->item_id);

                if ($w->kind === 'under_cost' && $w->voucher !== null) {
                    $add(VoucherAccess::canView($w->voucher->voucher_type), 'sale', 'panel.vouchers.show', $w->voucher_id);
                }
        }

        return $out;
    }

    /** "The heading Fuel", for the button that asks for no more of it. */
    public static function muteLabel(BookWarning $w): string
    {
        $what = BookWarning::SUBJECTS[$w->kind] === null || $w->subjectId() === null ? 'all' : $w->kind;

        return __('book_warnings.mute.'.match (true) {
            $what === 'all' => 'all',
            $w->topic === 'expense' => 'heading',
            default => 'one',
        }, ['name' => self::name($w), 'days' => Display::number(WarningSettings::get('mute_days'))]);
    }

    /** What the person asked to hear no more about, with names. @param Collection<int, BookWarningMute> $mutes @return array<string, string> id => words */
    public static function mutes(Collection $mutes): array
    {
        $out = [];

        // A row that was never saved: the same words as on the list, all names read at once.
        $rows = $mutes->map(function (BookWarningMute $m) {
            $column = BookWarning::SUBJECTS[$m->kind] ?? null;

            return (new BookWarning)->forceFill(['id' => (string) $m->getKey(), 'business_id' => $m->business_id, 'kind' => $m->kind, 'topic' => BookWarning::topicOf($m->kind), 'day' => $m->until, 'facts' => []] + ($column === null || $m->subject_id === null ? [] : [$column => $m->subject_id]));
        });
        self::load($rows);

        foreach ($rows as $w) {
            $all = $w->subjectId() === null;
            $out[(string) $w->id] = __('book_warnings.kinds.'.$w->kind).($all ? '' : ': '.self::name($w));
        }

        return $out;
    }

    private static function account(BookWarning $w): string
    {
        return (string) (app()->getLocale() === 'en' ? ($w->account?->name_en ?: $w->account?->name_bn) : $w->account?->name_bn);
    }

    private static function asset(BookWarning $w): string
    {
        return $w->asset === null ? '' : ($w->asset->asset_type === Vehicles::TYPE ? Vehicles::label($w->asset) : $w->asset->label());
    }

    private static function less(BookWarning $w, string $one, string $other): bool
    {
        return (float) $w->fact($one, 0) < (float) $w->fact($other, 0);
    }

    private static function day(string $day): string
    {
        return $day === '' ? '' : Display::date(CarbonImmutable::parse($day));
    }
}
