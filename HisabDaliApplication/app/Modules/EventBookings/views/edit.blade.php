{{-- M68.01 A booking is changed: first what would change ($preview), then it is saved. Needs what EventBookingController::editing gives. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable;
    $taka = fn (int $paisa) => rtrim(rtrim(Money::toTaka($paisa), '0'), '.');
    $say = fn (string $k, mixed $v) => match (true) { $k === 'day' => Display::date(CarbonImmutable::parse($v)), $k === 'total' => Money::show((int) $v), in_array($k, ['guests', 'charged'], true) => Display::number($v), $k === 'hall' && $v === '' => __('event_bookings.outside'), default => (string) $v === '' ? '…' : $v };
@endphp
<x-layouts.panel :title="__('event_bookings.form.change')">
    <a href="{{ route('panel.event_bookings.show', $booking) }}" class="btn-link !px-0">← {{ $booking->title }}</a>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('event_bookings.form.change') }}: {{ Display::digits($booking->code()) }}</h1>
    <form method="POST" action="{{ route('panel.event_bookings.update', $booking) }}" class="max-w-3xl" novalidate>@csrf @method('PUT')
        <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">{{ __('event_bookings.form.look') }}</button>
        @isset($preview)
            @php $changed = array_filter(array_keys($preview['after']), fn ($k) => ($k !== 'total' || $see) && $preview['before'][$k] !== $preview['after'][$k]); @endphp
            <section class="card mb-4 border-2 border-emerald-600" role="status"><h2 class="font-semibold">{{ __('event_bookings.preview.title') }}</h2>
                @if ($changed === [])<p class="mt-1">{{ __('event_bookings.preview.nothing') }}</p>
                @else<table class="mt-2 w-full text-sm"><thead><tr class="text-left text-gray-600"><th></th><th class="py-1">{{ __('event_bookings.preview.was') }}</th><th>{{ __('event_bookings.preview.will') }}</th></tr></thead><tbody>@foreach ($changed as $k)<tr class="border-t border-gray-100"><td class="py-1.5">{{ __('event_bookings.snap.'.$k) }}</td><td>{{ $say($k, $preview['before'][$k]) }}</td><td class="font-semibold">{{ $say($k, $preview['after'][$k]) }}</td></tr>@endforeach</tbody></table>@endif
                <button type="submit" name="sure" value="1" class="btn-primary mt-3 w-full !py-3 sm:w-auto">{{ __('event_bookings.form.sure') }}</button></section>
        @endisset
        <section class="card mb-4">@include('event_bookings::partials.event')<p class="help mt-2">{{ __('event_bookings.form.hall_new') }}</p>
            @if ($booking->state === 'held')<div class="mt-3 max-w-xs"><x-form.date name="held_until" :label="__('event_bookings.fields.held_until')" :value="$booking->held_until?->toDateString()" /></div>@endif</section>
        <section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('event_bookings.form.agreed') }}</h2>
            <ul class="divide-y divide-gray-100">@foreach ($booking->lines as $line)
                @php $n = 'lines['.$line->id.']'; @endphp
                <li class="py-2"><div class="grid grid-cols-2 items-start gap-2 sm:grid-cols-[2fr_1fr_1fr_auto]">
                    <div class="col-span-2 sm:col-span-1">@if ($line->kind === 'extra')<x-form.text :name="$n.'[name]'" :value="$line->name" maxlength="120" aria-label="{{ __('event_bookings.fields.extra') }}" />@else<p class="py-2 font-medium">{{ $line->name }}</p>@endif<p class="text-sm text-gray-600">{{ __('event_bookings.units.'.$line->unit) }}@if ($line->unit === 'per_guest') · {{ Display::number($line->qty) }}@endif</p></div>
                    <div>@if ($line->kind === 'extra' && $line->unit === 'fixed')<x-form.number :name="$n.'[qty]'" :value="$line->qty" :decimals="0" aria-label="{{ __('event_bookings.fields.qty') }}" />@endif</div>
                    <div>@if ($see && ($own || $line->list_paisa === null))<x-form.number :name="$n.'[rate]'" :value="$taka($line->rate_paisa)" aria-label="{{ __('event_bookings.fields.rate') }}" />@elseif ($see)<p class="py-2">{{ Money::show($line->rate_paisa) }}</p>@endif</div>
                    @if ($line->kind !== 'hall')<div class="-mt-4"><x-form.checkbox :name="$n.'[gone]'" :label="__('event_bookings.form.gone')" /></div>@endif</div></li>
            @endforeach</ul>
            <details class="mt-3" @if (old('rows') || $errors->hasAny(['packages.*', 'extras.*'])) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('event_bookings.form.add') }}</summary><div class="mt-2">@include('event_bookings::partials.rows')</div></details>
            @include('event_bookings::partials.discount')</section>
        <section class="card mb-4"><x-form.text name="reason" :label="__('event_bookings.form.why')" maxlength="200" /></section>
        <button type="submit" class="btn-{{ isset($preview) ? 'secondary' : 'primary' }} w-full !py-3 sm:w-auto">{{ __('event_bookings.form.look') }}</button>
    </form>
</x-layouts.panel>
