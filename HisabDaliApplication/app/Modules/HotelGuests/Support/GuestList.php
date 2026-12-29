<?php

namespace App\Modules\HotelGuests\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\HotelGuests\Models\HotelGuest;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * M69.03 The list of who was here, for the hotel and for an inspection:
 * room, names, from where, came, left. The numbers of papers only when the
 * caller has checked service.hotel.guest.paper and the gate is open; that
 * they were taken is a line of its own in the change log, as is every print
 * and export. Added by hand (batch 41).
 */
final class GuestList
{
    public const REPORT = 'service.hotel.guests';

    /** @return list<array{key: string, label: string}> */
    public static function columns(bool $numbers): array
    {
        return array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('hotel_guests.fields.'.$k)], ['room', 'name', 'from', 'to', 'nationality', 'in', 'out', 'paper', ...($numbers ? ['number'] : [])]);
    }

    /** @return array<string, string> */
    public static function row(HotelGuest $guest, bool $numbers): array
    {
        $words = $guest->words();

        return ['room' => Guests::room($guest), 'name' => (string) $words['name'], 'from' => (string) $words['from'], 'to' => (string) $words['to'], 'nationality' => $guest->foreign ? (string) $words['country'] : (string) __('hotel_guests.options.nationality.bd'),
            'in' => Guests::time($guest->in_at), 'out' => $guest->leftAt() === null ? (string) __('hotel_guests.list.still') : Guests::time($guest->leftAt()), 'paper' => $guest->seen_kind === null ? '' : (string) __('hotel_papers.kinds.'.$guest->seen_kind),
        ] + ($numbers ? ['number' => (string) $guest->paper?->number] : []);
    }

    /** Excel, CSV or the print page. @param Collection<int, HotelGuest> $guests */
    public static function respond(Business $business, User $user, ReportPeriod $period, Collection $guests, bool $numbers, string $format): Response
    {
        $rows = fn () => $guests->map(fn (HotelGuest $g) => self::row($g, $numbers))->all();
        $filters = $numbers ? [(string) __('hotel_guests.fields.number') => (string) __('hotel_guests.list.said_with')] : [];

        if ($format === 'print') {
            // At the desk without the right to export: a police officer asks at night.
            $entry = ReportRegistry::find(self::REPORT);
            $answer = response()->view('reports::print', ['business' => $business, 'user' => $user, 'entry' => $entry, 'title' => (string) __('hotel_guests.title'), 'period' => $period, 'columns' => self::columns($numbers), 'rows' => $rows(), 'totals' => null, 'money' => true, 'filters' => $filters]);
            Audit::record(self::REPORT.'.printed', summary: __('hotel_guests.audit.printed', [], 'bn'), meta: ['period' => $period->query(), 'rows' => $guests->count(), 'numbers' => $numbers], business: $business);
        } else {
            // Writes its own line in the change log.
            $answer = ReportExport::respond($business, $user, ReportRegistry::find(self::REPORT), $period, self::columns($numbers), $rows(), null, $format, true, $filters);
        }

        $answer->isSuccessful() && $numbers && Audit::record('service.hotel.guest.papers_listed', summary: __('hotel_papers.audit.listed', [], 'bn'), meta: ['period' => $period->query(), 'numbers' => $guests->filter(fn (HotelGuest $g) => $g->paper !== null)->count()], business: $business);
        $answer->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $answer;
    }
}
