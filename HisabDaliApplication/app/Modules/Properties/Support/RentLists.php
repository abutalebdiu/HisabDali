<?php

namespace App\Modules\Properties\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Flats\Support\Flats;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Properties\Models\RentUnit;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M55.01 Finding, paging, paper and file of the lists of a landlord. It only reads. Added by hand (batch 33). */
final class RentLists
{
    /** Units found by number or house, and by the name of a tenant for whoever may see tenants. @param Collection<int, RentUnit> $units @return Collection<int, RentUnit> */
    public static function units(Collection $units, string $words, ?string $state, bool $names): Collection
    {
        $key = Flats::key($words);

        return $units->filter(fn (RentUnit $u) => ($state === null || $u->state() === $state)
            && ($words === '' || ($key !== '' && str_starts_with($u->number_key, $key)) || mb_stripos((string) $u->house?->name, $words) !== false
                || ($names && $u->tenanciesNow->contains(fn ($t) => mb_stripos((string) $t->party?->name, $words) !== false))))->values();
    }

    /** @param Collection<int, mixed> $all */
    public static function page(Collection $all): LengthAwarePaginator
    {
        $per = (int) RentSettings::get('per_page');
        $page = LengthAwarePaginator::resolveCurrentPage();

        return (new LengthAwarePaginator($all->forPage($page, $per)->values(), $all->count(), $per, $page, ['path' => LengthAwarePaginator::resolveCurrentPath()]))->withQueryString();
    }

    /** "12 দিন ধরে খালি" is said on the page; here the day itself. */
    public static function days(?CarbonImmutable $since): ?int
    {
        return $since === null ? null : max(0, (int) CarbonImmutable::parse($since->toDateString())->diffInDays(CarbonImmutable::parse(RentSettings::today())));
    }

    /** @return list<string> */
    public static function unitColumns(bool $names, bool $rent): array
    {
        return array_values(array_filter(['no', 'house', 'number', 'kind', 'floor', 'sq_ft', 'state', 'since', $names ? 'tenant' : null, $rent ? 'rent' : null]));
    }

    /** Ready to show. @param Collection<int, RentUnit> $units @return list<array<string, string>> */
    public static function unitRows(Collection $units, bool $names, bool $rent): array
    {
        return $units->values()->map(function (RentUnit $u, int $i) use ($names, $rent) {
            $since = $u->stateSince() ?? ($names ? $u->tenanciesNow->first()?->from_on : null);
            $asked = $rent ? $u->content()['rent'] : null;

            return ['no' => Display::number($i + 1), 'house' => (string) $u->house?->label(), 'number' => $u->label(), 'kind' => $u->kindLabel(), 'floor' => $u->floorLabel(), 'sq_ft' => $u->sq_ft === null ? '' : Display::number($u->sq_ft), 'state' => $u->stateLabel(),
                'since' => $since === null ? '' : Display::date($since), 'tenant' => $names ? $u->tenanciesNow->map(fn ($t) => (string) $t->party?->name)->implode(', ') : '', 'rent' => $asked === null ? '' : Display::money($asked / 100)];
        })->all();
    }

    /**
     * A list on paper or as a file. The words of the columns are lang $words.columns.
     *
     * @param  list<string>  $columns
     * @param  list<array<string, string>>  $rows
     */
    public static function sheet(Business $business, User $user, string $words, array $columns, array $rows, string $back, bool $excel, bool $private): Response|View
    {
        $title = (string) __($words.'.title');
        // Written down when names or mobiles leave the page; how many, never whose.
        $private && Audit::record('home.rent.list_'.($excel ? 'exported' : 'printed'), $business, summary: __($words.'.audit.'.($excel ? 'exported' : 'printed'), [], 'bn'), meta: ['rows' => count($rows)], business: $business);

        if ($excel) {
            return ReportExport::excel(['business' => $business, 'user' => $user, 'title' => $title, 'period' => ReportPeriod::make('today', default: 'today'),
                'columns' => array_map(fn (string $k) => ['key' => $k, 'label' => (string) __($words.'.columns.'.$k)], $columns), 'rows' => $rows, 'totals' => null, 'filters' => []], str_replace('_', '-', $words).'.xlsx');
        }

        return view('properties::print.list', ['layout' => ['show_signature' => false, 'language' => app()->getLocale()] + PrintLayout::for($business, 'invoice', paper: 'a4'), 'title' => $title, 'docNumber' => '', 'docDate' => Display::date(now('Asia/Dhaka')),
            'words' => $words, 'columns' => $columns, 'rows' => $rows, 'back' => $back, 'private' => $private]);
    }
}
