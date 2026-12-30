{{-- M81.16 A request that waits inside an office, or what became of it. Needs $office, $me, $ask (item, option, place, asker, answerer, booking) and $price (what the provider asks now, or null). Added by hand (batch 48). --}}
@php
    use App\Modules\ServiceBookings\Support\Bookings; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Display;
    $t = fn (string $k, array $v = []) => __('service_offices.request.'.$k, $v); $waits = $ask->state === 'waiting'; $mine = (string) $ask->asked_by === (string) $me->user_id;
@endphp
<x-layouts.market :title="$t('title')" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        @include('service_offices::partials.head', ['here' => ''])
        <section class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            <h2 class="flex flex-wrap items-center gap-3 text-xl font-bold text-gray-900">{{ $ask->item?->label() }} <span @class(['rounded-full px-3 py-1 text-xs font-semibold', 'bg-amber-100 text-amber-900' => $waits, 'bg-emerald-100 text-emerald-800' => $ask->state === 'booked', 'bg-gray-100 text-gray-700' => ! $waits && $ask->state !== 'booked'])>{{ $t('states.'.$ask->state) }}</span></h2>
            @if ($waits && ! $me->may('approve'))<p class="mt-3 rounded-lg bg-teal-50 px-3 py-2 text-sm text-teal-900">{{ $t('nobody') }}</p>@endif
            @if ($ask->answer_why)<p class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-800">{{ $ask->answer_why }}</p>@endif
            <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[10rem_1fr]">
                <dt class="text-gray-500">{{ __('service_booking.show.service') }}</dt><dd class="font-medium text-gray-900">{{ $ask->item?->label() }}@if ($ask->option), {{ $ask->option->label() }}@endif × {{ Display::number($ask->quantity) }}</dd>
                <dt class="text-gray-500">{{ __('service_booking.show.when') }}</dt><dd class="font-medium text-gray-900">{{ W::when($ask->day, $ask->slot) }}</dd>
                <dt class="text-gray-500">{{ $t('place') }}</dt><dd>{{ $ask->place?->label }}, {{ $ask->place?->areaLabel() }}</dd>
                <dt class="text-gray-500">{{ $t('provider') }}</dt><dd>{{ $ask->provider_name }}</dd>
                <dt class="text-gray-500">{{ $t('asked_by') }}</dt><dd>{{ $t('answered', ['name' => $ask->asker?->name ?? '-', 'time' => W::time($ask->created_at)]) }}</dd>
                @if ($ask->reference)<dt class="text-gray-500">{{ $t('reference') }}</dt><dd>{{ $ask->reference }}</dd>@endif
                @if ($ask->problem)<dt class="text-gray-500">{{ __('service_booking.fields.problem') }}</dt><dd class="whitespace-pre-line break-words">{{ $ask->problem }}</dd>@endif
                @if ($waits)<dt class="text-gray-500">{{ $t('price') }}</dt><dd class="font-semibold text-gray-900">{{ $price === null ? $t('price_gone') : W::price($ask->item->price_type, $ask->quantity, $price['unit_paisa'], $price['visit_paisa'], $price['estimate_paisa']) }}</dd>@endif
                @if (! $waits && $ask->answerer)<dt class="text-gray-500">{{ $t('states.'.$ask->state) }}</dt><dd>{{ $t('answered', ['name' => $ask->answerer->name, 'time' => W::time($ask->answered_at)]) }}</dd>@endif
            </dl>
            @if ($ask->photos)<p class="mt-3 flex flex-wrap gap-2">@foreach ($ask->photos as $n => $path)<a href="{{ route('account.service_offices.requests.photo', [$office, $ask, $n]) }}"><img src="{{ route('account.service_offices.requests.photo', [$office, $ask, $n]) }}" alt="{{ __('service_booking.show.photo', ['n' => Display::number($n + 1)]) }}" loading="lazy" class="h-28 w-28 rounded-lg object-cover"></a>@endforeach</p>@endif
            @if ($ask->state === 'booked' && $ask->booking)<p class="mt-4"><a href="{{ route('account.service_offices.bookings.show', [$office, $ask->booking->number]) }}" class="btn-primary h-12">{{ $t('booking') }}</a></p>@endif
            @if ($waits && $me->may('approve'))
                @if ($price !== null)
                    <form method="POST" action="{{ route('account.service_offices.requests.approve', [$office, $ask]) }}" class="mt-5">
                        @csrf
                        <input type="hidden" name="seen" value="{{ Bookings::seen($price) }}">
                        <button type="submit" class="btn-primary h-14 w-full text-lg">{{ $t('approve') }}</button>
                        <p class="help">{{ $t('approve_help') }}</p>
                    </form>
                @endif
                <details class="mt-3" @if ($errors->has('why')) open @endif>
                    <summary class="flex h-12 cursor-pointer items-center justify-center rounded-xl border border-gray-300 px-6 font-semibold text-gray-800 hover:bg-gray-50">{{ $t('refuse') }}</summary>
                    <form method="POST" action="{{ route('account.service_offices.requests.refuse', [$office, $ask]) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.text name="why" :label="__('service_offices.fields.why')" maxlength="250" :help="__('service_offices.form.optional')" /><button type="submit" class="btn-danger h-12">{{ $t('refuse') }}</button></form>
                </details>
            @endif
            @if ($waits && $mine)
                <form method="POST" action="{{ route('account.service_offices.requests.take_back', [$office, $ask]) }}" class="mt-4">@csrf<button type="submit" class="btn-secondary h-11">{{ $t('take_back') }}</button></form>
            @endif
        </section>
    </div>
</x-layouts.market>
