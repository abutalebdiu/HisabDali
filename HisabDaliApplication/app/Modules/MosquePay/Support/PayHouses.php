<?php

namespace App\Modules\MosquePay\Support;

use App\Models\Business;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Support\Facades\Lang;

/**
 * M48.03, M73.04, M76.03 Whose pay a page or a row belongs to: a mosque
 * (khatib, imam, muazzin, khadem), a school or madrasa (teachers and staff)
 * or a doctor's chamber (assistants; batch 44). The
 * tables and the code are the same; module, permissions, vouchers, posts,
 * the names of the routes and a few words are of the house. On a page the
 * house comes from the route defaults ("house"), never from what somebody
 * sends; everywhere else it is the one whose module is on. Added by hand
 * (batch 43).
 */
final class PayHouses
{
    public const MOSQUE = 'mosque';

    public const SCHOOL = 'school';

    /** Batch 44 (M76.03): assistants of a doctor's chamber. */
    public const CHAMBER = 'chamber';

    /** house => module, area of permissions, voucher of a month, voucher of money given, start of the route names, posts */
    private const ALL = [
        self::MOSQUE => ['module' => 'M48', 'area' => 'community.mosque', 'wage' => 'mosque_wage', 'pay' => 'mosque_wage_pay', 'route' => 'mosque_pay', 'posts' => ['khatib', 'imam', 'muazzin', 'khadem', 'other']],
        self::SCHOOL => ['module' => 'M73', 'area' => 'education.school', 'wage' => 'school_wage', 'pay' => 'school_wage_pay', 'route' => 'school_pay', 'posts' => ['head', 'teacher', 'accountant', 'assistant', 'ayah', 'guard', 'cook', 'other']],
        self::CHAMBER => ['module' => 'M76', 'area' => 'health.chamber', 'wage' => 'chamber_wage', 'pay' => 'chamber_wage_pay', 'route' => 'chamber_pay', 'posts' => ['chamber_assistant', 'receptionist', 'cleaner', 'other']],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    /** @return array{module: string, area: string, wage: string, pay: string, route: string, posts: list<string>} */
    public static function get(string $house): array
    {
        return self::ALL[$house] ?? throw new \InvalidArgumentException('Unknown house: '.$house);
    }

    /** The house of a business: that of the page that is open, else the first whose module is on. */
    public static function of(?Business $business): string
    {
        // The route has its module as middleware: nothing is left to ask, on a list of many people neither.
        $page = (string) (request()->route()?->defaults['house'] ?? '');

        if (isset(self::ALL[$page])) {
            return $page;
        }

        $on = $business?->enabledModules() ?? [];

        return array_key_first(array_filter(self::ALL, fn (array $h) => in_array($h['module'], $on, true))) ?? self::MOSQUE;
    }

    /** "education.school.pay.paid": where permissions and lines of the change log of a business begin. */
    public static function key(Business $business, string $ending): string
    {
        return self::ALL[self::of($business)]['area'].'.pay.'.$ending;
    }

    /** The address of a page of the open business. */
    public static function route(string $page, mixed $with = []): string
    {
        return route('panel.'.self::ALL[self::of(CurrentBusiness::get())]['route'].'.'.$page, $with);
    }

    /** pay.view and pay.manage in the open business. */
    public static function allows(string $ending): bool
    {
        $business = CurrentBusiness::get();

        return $business !== null && Access::allows(self::key($business, $ending));
    }

    /** A mosque and a school keep money in funds; a chamber has none, so nothing on its pages asks for one (batch 44). */
    public static function funds(?Business $business): bool
    {
        return self::of($business) !== self::CHAMBER;
    }

    /** Batch 45 (M76.04): the chambers an assistant can belong to; none for a mosque, a school and a doctor with one chamber. @return array<string, string> id => name */
    public static function places(?Business $business = null): array
    {
        $business ??= CurrentBusiness::get();

        return $business === null || self::of($business) !== self::CHAMBER ? [] : \App\Modules\ChamberPlaces\Support\Places::options($business, true);
    }

    /** Batch 45: the operation of the chamber of somebody, for the lines of his pay; null everywhere else. */
    public static function operation(\App\Modules\MosquePay\Models\MosqueStaff $staff): ?string
    {
        return $staff->place_id === null ? null : \App\Modules\ChamberPlaces\Support\Places::operation((string) $staff->business_id, $staff->place_id);
    }

    /** Words of the pages: a school and a chamber have their own where those of a mosque do not fit (lang mosque_pay.for_school, for_chamber). @param array<string, mixed> $values */
    public static function say(string $key, array $values = [], ?string $locale = null): mixed
    {
        return self::words(CurrentBusiness::get(), $key, $values, $locale);
    }

    /** The same for a business that need not be the open one. @param array<string, mixed> $values */
    public static function words(?Business $business, string $key, array $values = [], ?string $locale = null): mixed
    {
        $own = 'mosque_pay.for_'.self::of($business).'.'.$key;

        return __(Lang::has($own, $locale) ? $own : 'mosque_pay.'.$key, $values, $locale);
    }

    /** Posts to choose from. @return array<string, string> */
    public static function posts(?Business $business = null): array
    {
        return collect(self::ALL[self::of($business ?? CurrentBusiness::get())]['posts'])->mapWithKeys(fn (string $p) => [$p => self::post($p)])->all();
    }

    /** The name of a post, of whichever house. */
    public static function post(string $post, ?string $locale = null): string
    {
        $house = (string) array_key_first(array_filter(self::ALL, fn (array $h) => in_array($post, $h['posts'], true)));

        return (string) __($house === self::MOSQUE || $house === '' ? 'mosque_pay.posts.'.$post : 'mosque_pay.for_'.$house.'.posts.'.$post, [], $locale);
    }

    /** The place of a post in a list. */
    public static function place(string $post): int
    {
        return (int) array_search($post, array_merge(...array_column(self::ALL, 'posts')), true);
    }

    /** The house whose pay this voucher type writes; null for every other type. */
    public static function ofVoucher(string $type): ?string
    {
        foreach (self::ALL as $house => $h) {
            if ($type === $h['wage'] || $type === $h['pay']) {
                return $house;
            }
        }

        return null;
    }
}
