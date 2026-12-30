<?php

namespace App\Modules\ServiceBookings\Support;

use App\Models\User;
use App\Modules\Addresses\Support\Addresses;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Models\ServiceOption;
use App\Modules\ServiceCatalog\Support\Areas;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceMembers\Support\MemberView;
use App\Modules\ServiceOffices\Support\OfficeRequests;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\Availability;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\ServiceProviders\Support\ProviderCard;
use App\Modules\Storefront\Support\BuyerArea;
use App\Support\BanglaInput;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * M81.04 What the booking form shows: every choice from the address of the
 * page, else from what was kept over the login, else a good start (the
 * buyer's place, the first time somebody is free). What makes no sense in
 * the address is left out without a word. Reads only. Added by hand (batch 22).
 */
final class BookingForm
{
    /** @return array<string, mixed> for the view service_bookings::site.book */
    public static function of(Request $request, ServiceItem $item): array
    {
        $user = $request->user();
        $kept = KeptBooking::of($request, $item->slug);
        $pick = function (string $key) use ($request, $kept): ?string {
            $value = $request->query($key) ?? $kept[$key] ?? null;

            return is_scalar($value) && (string) $value !== '' ? trim((string) BanglaInput::digits((string) $value)) : null;
        };

        $option = $item->options->first(fn (ServiceOption $o) => (string) $o->getKey() === $pick('option')) ?? $item->options->first();
        $most = max(1, (int) ServiceSettings::get('quantity_max'));
        $quantity = max(1, min($most, (int) ($pick('quantity') ?? 1)));
        $wanted = $pick('provider') === null ? null : Provider::query()->bookable()->where('slug', $pick('provider'))->first();
        // M81.16 (batch 48): booked for an office, at one of its places.
        $office = OfficeRequests::place($user, $pick('for'));
        MemberView::forOffice($office?->service_office_id);
        [$district, $upazila, $line, $saved] = $office === null ? self::place($request, $user, $kept, $wanted) : [$office->district, $office->upazila, $office->address_line, null];
        $sort = in_array($request->query('sort'), Offers::SORTS, true) ? (string) $request->query('sort') : 'near';
        $open = Areas::isOpen($district, $upazila, $item);
        $ready = $upazila !== null && $open;

        // Everybody who works there, with the first free time of each.
        $all = $ready ? Offers::cards($item, $district, $upazila, $option, $quantity, sort: $sort) : collect();
        [$day, $slot] = self::time($pick('day'), $pick('slot'), $all, $wanted);
        $cards = $ready ? Offers::cards($item, $district, $upazila, $option, $quantity, $day, $slot, $sort) : collect();
        $chosen = $wanted === null ? null : $cards->first(fn (ProviderCard $c) => $c->provider->is($wanted));

        return [
            'item' => $item, 'option' => $option, 'quantity' => $quantity, 'most' => $most, 'district' => $district, 'upazila' => $upazila, 'line' => $line, 'day' => $day, 'slot' => $slot, 'slots' => Slots::all(), 'sort' => $sort,
            'open' => $open, 'ready' => $ready, 'cards' => $cards, 'wanted' => $wanted, 'chosen' => $chosen, 'busy' => $wanted !== null && $chosen === null ? $all->first(fn (ProviderCard $c) => $c->provider->is($wanted)) : null,
            'others' => $cards->isEmpty() ? $all->filter(fn (ProviderCard $c) => $c->next !== null)->values() : collect(),
            'addresses' => Addresses::of($user), 'saved' => $saved, 'kept' => $kept, 'user' => $user, 'office' => $office,
            'choices' => array_filter(['option' => $option === null ? null : (string) $option->getKey(), 'quantity' => (string) $quantity, 'district' => $district, 'upazila' => $upazila, 'day' => $day, 'slot' => $slot, 'provider' => $wanted?->slug, 'sort' => $sort === 'near' ? null : $sort, 'for' => $office === null ? null : (string) $office->getKey()], fn ($v) => $v !== null),
        ];
    }

    /** Day and slot of the page: those asked for, else the first time anybody (or the wanted one) is free, else tomorrow. @param Collection<int, ProviderCard> $all @return array{0: string, 1: string} */
    public static function time(?string $day, ?string $slot, Collection $all, ?Provider $wanted = null): array
    {
        $slots = Slots::all();
        $day = $day !== null && Availability::inWindow($day) ? $day : null;
        $slot = $slot !== null && in_array($slot, $slots, true) ? $slot : null;

        if ($day === null && $slot === null) {
            $next = $all->first(fn (ProviderCard $c) => $wanted !== null && $c->provider->is($wanted))?->next
                ?? $all->pluck('next')->filter()->sortBy(fn (array $n) => $n['day'].$n['slot'])->first();
            $day = $next['day'] ?? null;
            $slot = $next['slot'] ?? null;
        }

        return [$day ?? now('Asia/Dhaka')->addDay()->toDateString(), $slot ?? $slots[min(1, max(0, count($slots) - 1))] ?? '11-13'];
    }

    /** @param array<string, mixed> $kept @return array{0: string, 1: ?string, 2: ?string, 3: ?string} district, upazila, the line of the address, and which saved address it is */
    private static function place(Request $request, ?User $user, array $kept, ?Provider $wanted): array
    {
        $addresses = collect(Addresses::of($user));

        // One of the saved addresses was pressed.
        if (($a = $addresses->firstWhere('id', $request->query('saved'))) !== null) {
            return [$a['district'], $a['upazila'], $a['line'], $a['id']];
        }

        $valid = fn (mixed $d) => is_string($d) && Locations::district($d) !== null;
        $asked = $request->query('district') ?? $kept['district'] ?? null;
        $home = $addresses->firstWhere('default', true);

        if ($valid($asked)) {
            $district = $asked;
            $upazila = $request->query('upazila') ?? ($request->query('district') === null ? $kept['upazila'] ?? null : null);
        } else {
            $district = BuyerArea::district() ?? $home['district'] ?? $wanted?->district ?? 'dhaka';
            $upazila = null;
        }

        if ($upazila === null) {
            $upazila = BuyerArea::district() === $district ? BuyerArea::upazila() : null;
            $upazila ??= ($home['district'] ?? null) === $district ? $home['upazila'] : null;
        }

        $upazila = is_string($upazila) && Upazilas::valid($district, $upazila) ? Upazilas::current($district, $upazila) : null;
        $same = $addresses->first(fn (array $a) => $a['district'] === $district && $a['upazila'] === $upazila);

        return [$district, $upazila, $same['line'] ?? null, $same['id'] ?? null];
    }
}
