{{-- M44.03 What a change makes of a booking, before it is written. Needs $booking, $draft (Bookings::draft), $sent (the boxes of the form), $names. Added by hand (batch 27). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\TravelBookings\Support\BookingWords; use App\Support\Display; $change = $draft['total'] - $draft['was']; $days = collect($draft['before'])->pluck('due_on')->merge(collect($draft['after'])->pluck('due_on'))->unique()->sort(); @endphp
<x-layouts.panel :title="__('travel_bookings.review_title')">
    <p class="text-sm"><a href="{{ route('panel.travel_bookings.show', $booking) }}" class="hover:underline">{{ Display::digits($booking->number()) }} · {{ $booking->party?->name }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('travel_bookings.review_title') }}</h1>
    <div class="max-w-3xl space-y-4">
        @if ($draft['moved'])<p class="card text-sm">{{ __('travel_bookings.review.group', ['from' => $booking->group->label(), 'to' => $draft['group']->label()]) }}</p>@endif
        <section class="card" aria-labelledby="people-title">
            <h2 id="people-title" class="font-semibold">{{ __('travel_bookings.parts.who') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100 text-sm">
                @foreach ($draft['lines'] as $i => $one)
                    <li class="flex justify-between gap-3 py-2"><span @class(['text-gray-500 line-through' => $one['out']])>{{ $names && $one['line']->who() ? $one['line']->who() : __('travel_bookings.person', ['n' => Display::number($i + 1)]) }}</span>
                        <span class="text-right">@if ($one['out']){{ __('travel_bookings.drops_out') }}@else{{ Money::show($one['price_paisa']) }}@if ($one['price_paisa'] !== $one['line']->price_paisa)<span class="block text-xs text-gray-600">{{ __('travel_bookings.review.was', ['amount' => Money::show($one['line']->price_paisa)]) }}</span>@endif @endif</span></li>
                @endforeach
                @foreach ($draft['new'] as $one)<li class="flex justify-between gap-3 py-2"><span>{{ __('travel_bookings.review.new') }}@if ($one['price_name']) · {{ $one['price_name'] }}@endif · {{ __('travel_packages.for_whom.'.$one['for_whom']) }}</span><span>{{ Money::show($one['price_paisa']) }}</span></li>@endforeach
            </ul>
        </section>
        <section class="card" aria-labelledby="sum-title">
            <h2 id="sum-title" class="mb-2 font-semibold">{{ __('travel_bookings.parts.money') }}</h2>
            <dl class="grid grid-cols-[1fr_auto] gap-y-1 text-sm">
                <dt>{{ __('travel_bookings.review.old_total') }}</dt><dd class="text-right">{{ Money::show($draft['was']) }}</dd>
                @if ($draft['discount'] > 0)<dt>{{ __('travel_bookings.money.discount') }}</dt><dd class="text-right">− {{ Money::show($draft['discount']) }}</dd>@endif
                <dt class="font-semibold">{{ __('travel_bookings.review.new_total') }}</dt><dd class="text-right font-semibold">{{ Money::show($draft['total']) }}</dd>
                <dt>{{ __($change >= 0 ? 'travel_bookings.review.more' : 'travel_bookings.review.less') }}</dt><dd class="text-right">{{ Money::show(abs($change)) }}</dd>
                <dt>{{ __('travel_bookings.money.paid') }}</dt><dd class="text-right">{{ Money::show($draft['paid']) }}</dd>
                @if ($draft['over'] > 0)<dt class="font-semibold text-rose-700">{{ __('travel_bookings.money.over') }}</dt><dd class="text-right font-semibold text-rose-700">{{ Money::show($draft['over']) }}</dd>@endif
            </dl>
        </section>
        <section class="card" aria-labelledby="dues-title">
            <h2 id="dues-title" class="font-semibold">{{ __('travel_bookings.parts.dues') }}</h2>
            <p class="help">{{ __('travel_bookings.review.dues_help') }}</p>
            @php $of = fn (array $rows, string $day) => collect($rows)->firstWhere('due_on', $day)['paisa'] ?? 0; @endphp
            <table class="mt-2 w-full text-sm">
                <thead><tr class="text-left text-gray-600"><th class="py-1 font-medium">{{ __('travel_bookings.fields.day') }}</th><th class="py-1 text-right font-medium">{{ __('travel_bookings.review.before') }}</th><th class="py-1 text-right font-medium">{{ __('travel_bookings.review.after') }}</th></tr></thead>
                <tbody class="divide-y divide-gray-100">@foreach ($days as $day)@php [$a, $b] = [$of($draft['before'], $day), $of($draft['after'], $day)]; @endphp<tr><td class="py-1">{{ BookingWords::day($day) }}</td><td class="py-1 text-right text-gray-600">{{ $a > 0 ? Money::show($a) : '' }}</td><td @class(['py-1 text-right', 'font-semibold' => $a !== $b])>{{ $b > 0 ? Money::show($b) : '' }}</td></tr>@endforeach</tbody>
            </table>
        </section>
        <form method="POST" action="{{ route('panel.travel_bookings.update', $booking) }}" class="flex flex-wrap gap-2">
            @csrf @method('PUT') <input type="hidden" name="seen" value="{{ $draft['seen'] }}"><input type="hidden" name="group_id" value="{{ $sent['group_id'] }}">
            @foreach ((array) ($sent['lines'] ?? []) as $id => $one)<input type="hidden" name="lines[{{ $id }}][price_id]" value="{{ $one['price_id'] ?? '' }}">@if ($one['out'] ?? false)<input type="hidden" name="lines[{{ $id }}][out]" value="1">@endif @endforeach
            @foreach ((array) ($sent['counts'] ?? []) as $id => $n)<input type="hidden" name="counts[{{ $id }}]" value="{{ $n }}">@endforeach
            <input type="hidden" name="discount" value="{{ $sent['discount'] ?? '' }}"><input type="hidden" name="note" value="{{ $sent['note'] ?? '' }}">
            <button type="submit" class="btn-primary">{{ __('travel_bookings.buttons.confirm') }}</button>
            <a href="{{ route('panel.travel_bookings.edit', [$booking, 'group' => $sent['group_id']]) }}" class="btn-secondary">{{ __('travel_bookings.buttons.edit_again') }}</a>
        </form>
    </div>
</x-layouts.panel>
