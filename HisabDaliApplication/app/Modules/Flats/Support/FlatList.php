<?php

namespace App\Modules\Flats\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Models\FlatPerson;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** M50.01 The list of flats, and the list of owners and tenants with its paper and file. It only reads. Added by hand (batch 31). */
final class FlatList
{
    /** Flats found by number, block or the name of somebody of now. @param Collection<int, Flat> $flats @return Collection<int, Flat> */
    public static function find(Collection $flats, string $words, ?string $state = null, ?string $block = null): Collection
    {
        return $flats->filter(fn (Flat $f) => ($state === null || $f->state === $state) && ($block === null || (string) $f->block === $block)
            && ($words === '' || self::flatFits($f, $words) || $f->peopleNow->contains(fn (FlatPerson $p) => self::nameFits((string) $p->party?->name, $words))))->values();
    }

    /** @param Collection<int, mixed> $all */
    public static function page(Collection $all): LengthAwarePaginator
    {
        $per = (int) FlatSettings::get('per_page');
        $page = LengthAwarePaginator::resolveCurrentPage();

        return (new LengthAwarePaginator($all->forPage($page, $per)->values(), $all->count(), $per, $page, ['path' => LengthAwarePaginator::resolveCurrentPath()]))->withQueryString();
    }

    /** Owners and tenants found by name, flat or, for whoever may see it, mobile. @return Collection<int, object> as Flats::people() */
    public static function people(Business $business, string $words, ?string $kind, bool $mobiles): Collection
    {
        $digits = (string) preg_replace('/\D+/', '', (string) BanglaInput::digits($words));

        return Flats::people($business)->filter(fn (object $r) => ($kind === null || $r->kind === $kind)
            && ($words === '' || self::flatFits($r->flat, $words) || self::nameFits((string) $r->party->name, $words) || ($mobiles && strlen($digits) >= 4 && str_contains((string) $r->party->mobile, $digits))))->values();
    }

    /** @return list<string> */
    public static function columns(bool $mobiles): array
    {
        return array_values(array_filter(['no', 'flat', 'kind', 'name', $mobiles ? 'mobile' : null, 'from', 'sms']));
    }

    /** Ready to show. @param Collection<int, object> $people @return list<array<string, string>> */
    public static function rows(Collection $people, bool $mobiles): array
    {
        return $people->values()->map(fn (object $r, int $i) => ['no' => Display::number($i + 1), 'flat' => $r->flat->label(), 'kind' => $r->row->kindLabel(), 'name' => (string) $r->party->name, 'mobile' => $mobiles ? PeopleList::mobile($r->party->mobile) : '',
            'from' => $r->from === null ? '' : Display::date($r->from), 'sms' => (string) __($r->sms_ok ? 'ui.yes' : 'ui.no')])->all();
    }

    /** Written down when the list leaves the page. */
    public static function left(Business $business, string $how, bool $mobiles, int $n): void
    {
        Audit::record('community.building.flat.people_'.$how, $business, summary: __('flats.audit.'.$how, ['n' => Display::number($n)], 'bn'), meta: ['people' => $n, 'mobiles' => $mobiles], business: $business);
    }

    /** @param Collection<int, object> $people */
    public static function excel(Business $business, User $user, Collection $people, bool $mobiles): Response
    {
        self::left($business, 'exported', $mobiles, $people->count());

        return ReportExport::excel(['business' => $business, 'user' => $user, 'title' => (string) __('flats.people.title'), 'period' => ReportPeriod::make('today', default: 'today'),
            'columns' => array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('flats.people.columns.'.$k)], self::columns($mobiles)), 'rows' => self::rows($people, $mobiles), 'totals' => null, 'filters' => []], 'flat-people.xlsx');
    }

    private static function flatFits(Flat $flat, string $words): bool
    {
        $key = Flats::key($words);

        return $key !== '' && (str_starts_with($flat->number_key, $key) || str_contains($flat->block_key.$flat->number_key, $key) && mb_strlen($key) >= 3);
    }

    private static function nameFits(string $name, string $words): bool
    {
        return mb_stripos($name, $words) !== false;
    }
}
