<?php

namespace App\Modules\GearHires\Support;

use App\Models\Business;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventGears\Support\GearSettings;
use App\Modules\GearHires\Models\GearHire;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** M68.05 The lists of things lent: due to go out, out now, late, who owes, whose money is still here, over, called off. Reads only. Added by hand (batch 41). */
final class HireList
{
    public const TABS = ['promised', 'out', 'late', 'owes', 'give', 'back', 'cancelled'];

    /** @return Builder<GearHire> */
    public static function query(Business $business, string $tab): Builder
    {
        $today = GearSettings::today();
        $of = fn (string $state) => Hires::query($business)->where('gear_hires.state', $state);

        return match ($tab) {
            'promised' => $of(GearHire::PROMISED)->orderBy('out_on')->orderBy('id'),
            'out' => $of(GearHire::OUT)->orderBy('back_on')->orderBy('id'),
            'late' => $of(GearHire::OUT)->where('back_on', '<', $today)->whereHas('lines', fn ($l) => $l->whereRaw('coalesce(out_qty, 0) > whole + broken + missing'))->orderBy('back_on')->orderBy('id'),
            'owes', 'give' => Hires::query($business)->whereIn('gear_hires.id', self::withMoney($business, $tab))->orderBy('out_on')->orderBy('id'),
            default => $of($tab)->orderByDesc('out_on')->orderByDesc('id'),
        };
    }

    /**
     * What a customer owes for all hires, and what stands for them.
     *
     * @return array{party: Party, hires: Collection<int, GearHire>, money: array<string, array<string, int>>, due: int, over: int, deposit: int}
     */
    public static function ofParty(Business $business, Party $party): array
    {
        $hires = Hires::query($business)->where('party_id', $party->getKey())->with(['operation', 'lines'])->orderByDesc('out_on')->orderByDesc('id')->limit(300)->get()->each(fn (GearHire $h) => $h->setRelation('party', $party));
        $money = HireMoney::figuresOf($business, $hires);
        $done = $hires->reject(fn (GearHire $h) => $h->isOpen())->map(fn (GearHire $h) => $money[(string) $h->getKey()]);

        return ['party' => $party, 'hires' => $hires, 'money' => $money, 'due' => (int) $done->sum('due'), 'over' => (int) $done->sum('over'), 'deposit' => (int) array_sum(array_column($money, 'deposit'))];
    }

    /** Hires that are over with money open: owed by the customer, or of the customer. @return list<string> */
    private static function withMoney(Business $business, string $tab): array
    {
        // Only a customer whose account is not even can owe something or have money here, or one with more than one hire or an event of ours: they can come out even.
        $uneven = array_map(strval(...), array_keys(array_filter(SalesBook::receivables((string) $business->getKey()), fn (int $paisa) => $paisa !== 0)));
        $many = Hires::query($business)->groupBy('party_id')->havingRaw('count(*) > 1')->select('party_id')->toBase();
        $events = Bookings::query($business)->select('party_id')->toBase();
        $held = $tab === 'give' ? HireMoney::held($business) : [];
        $hires = Hires::query($business)->whereIn('state', [GearHire::BACK, GearHire::CANCELLED])->where(fn ($q) => $q->whereIn('party_id', $uneven)->orWhereIn('party_id', $many)->orWhereIn('party_id', $events)->orWhereIn('id', array_keys($held)))->get();
        $money = HireMoney::figuresOf($business, $hires);

        return array_keys(array_filter($money, fn (array $m) => $tab === 'owes' ? $m['due'] > 0 : $m['over'] + max(0, $m['deposit']) > 0));
    }
}
