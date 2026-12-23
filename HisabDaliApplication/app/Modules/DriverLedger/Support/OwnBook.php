<?php

namespace App\Modules\DriverLedger\Support;

use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\DailyDeposits\Models\DailyDeposit;
use App\Modules\DailyDeposits\Support\DailySettings;
use App\Modules\DailyDeposits\Support\DriverMoney;
use App\Modules\DailyDeposits\Support\Roster;
use App\Modules\DriverLedger\Models\DriverNote;
use App\Modules\DriverLedger\Models\DriverView;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\VehicleIncidents\Support\Incidents;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * M38.06 What a driver reads on the own page, and nothing else: his own
 * dues, what he handed in, his balance, the vehicle and shift of today and
 * his part of accidents. No reason or note the business wrote for itself, no
 * name of a member, account of money, other driver, or income of a vehicle
 * passes here. Only for a view DriverViews::find() gave. Reads only. Added
 * by hand (batch 24).
 */
final class OwnBook
{
    /** @return array<string, mixed> */
    public static function of(DriverView $view): array
    {
        $today = DailySettings::today();
        $id = (string) $view->business_id;
        $party = (string) $view->party_id;

        $balance = DriverMoney::due($id, $party);
        $now = self::today($view);
        // What was paid ahead covers today as well.
        $now['left'] = min($now['left'], max(0, $balance));

        return [
            'today' => $now, 'balance' => $balance, 'duties' => self::duties($view), 'shares' => self::shares($view),
            'book' => DriverBook::statement($view->business, $view->party, CarbonImmutable::parse($today)->subDays((int) LedgerSettings::get('own_days') - 1)->toDateString(), $today),
            'notes' => DriverNote::query()->withoutGlobalScope('business')->where('driver_view_id', $view->getKey())->orderByDesc('created_at')->orderByDesc('id')->limit(20)->get(),
        ];
    }

    /**
     * Today in three figures.
     *
     * @return array{written: bool, stood: bool, due: int, brings: bool, in: int, let: int, left: int} written = the day is in the list of the business already
     */
    public static function today(DriverView $view): array
    {
        $day = DailySettings::today();
        $rows = DailyDay::query()->withoutGlobalScope('business')->where('business_id', $view->business_id)->where('party_id', $view->party_id)->where('day', $day)->where('state', '!=', DailyDay::DROPPED)->with(['dueVoucher', 'letOffs.voucher'])->get();
        $in = (int) DailyDeposit::query()->withoutGlobalScope('business')->where('business_id', $view->business_id)->where('party_id', $view->party_id)->where('day', $day)->live()->sum('amount_paisa');
        $due = (int) $rows->sum(fn (DailyDay $r) => $r->due());
        $let = (int) $rows->sum(fn (DailyDay $r) => $r->letOff());
        $brings = $rows->contains(fn (DailyDay $r) => $r->mode === DailyDay::VARIABLE && ! $r->stood());

        return ['written' => $rows->isNotEmpty(), 'stood' => $rows->isNotEmpty() && $rows->every(fn (DailyDay $r) => $r->stood()), 'due' => $due, 'brings' => $brings, 'in' => $in, 'let' => $let, 'left' => max(0, $due - $let - $in)];
    }

    /** Vehicle and shift of today. @return list<array{vehicle: string, shift: string, hours: ?string}> */
    private static function duties(DriverView $view): array
    {
        return Roster::on((string) $view->business_id, DailySettings::today())->filter(fn (VehicleDuty $d) => (string) $d->driver_id === (string) $view->driver_id)
            ->map(fn (VehicleDuty $d) => ['vehicle' => Roster::label($d->vehicle), 'shift' => (string) $d->shift, 'hours' => $d->clock('starts_at') && $d->clock('ends_at') ? $d->clock('starts_at').' – '.$d->clock('ends_at') : null])->values()->all();
    }

    /** His part of accidents and fines (M37.06), without the reason the business wrote. @return Collection<int, array{day: string, label: string, paisa: int, left: ?int, state: string}> */
    private static function shares(DriverView $view): Collection
    {
        // Off for the business is off here too.
        if (! class_exists(Incidents::class) || ! ModuleSwitch::on($view->business, 'M37')) {
            return collect();
        }

        return Incidents::sharesOf((string) $view->business_id, (string) $view->party_id)->map(fn (array $s) => ['day' => $s['day'], 'label' => $s['label'], 'paisa' => $s['paisa'], 'left' => $s['left'] ?? null, 'state' => $s['state']]);
    }
}
