{{-- M61.02 Seasons of the storage, a new one, and the rules of the storage. Needs $seasons, $current, $today, $settings, $mayManage, $next (year). Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('cold_seasons.title')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('cold_seasons.title') }}</h1>
    @include('cold_lots::partials.nav', ['at' => 'seasons'])
    @if ($seasons->isEmpty())<p class="card mb-4 max-w-2xl text-gray-600">{{ __('cold_seasons.none') }}</p>@endif
    <ul class="mb-6 space-y-3">
        @foreach ($seasons as $season)
            <li><a href="{{ route('panel.cold_seasons.show', $season) }}" class="card block">
                <span class="flex flex-wrap items-center justify-between gap-2"><span class="text-lg font-semibold">{{ $season->name }}</span>@if ($season->getKey() === $current)<span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-800">{{ __('cold_seasons.now') }}</span>@endif</span>
                <span class="block text-sm text-gray-600">{{ __('cold_seasons.days', ['from' => Display::date($season->starts_on), 'to' => Display::date($season->ends_on)]) }}</span>
                <span class="mt-1 block text-sm">@forelse ($season->rates->whereNull('party_id')->take(4) as $rate){{ $loop->first ? '' : ' · ' }}{{ $rate->goods }}@if ($rate->sack_kilos) {{ __('cold_seasons.of_kilos', ['n' => Display::number($rate->sack_kilos)]) }}@endif: {{ Money::show($rate->rent_paisa) }}@empty<span class="text-amber-900">{{ __('cold_seasons.no_rate') }}</span>@endforelse</span>
            </a></li>
        @endforeach
    </ul>
    @if ($mayManage)
        <section class="card mb-6 max-w-2xl">
            <h2 class="mb-3 text-lg font-semibold">{{ __('cold_seasons.new') }}</h2>
            <form method="POST" action="{{ route('panel.cold_seasons.store') }}" class="grid gap-4 sm:grid-cols-2" novalidate>
                @csrf
                @include('cold_rooms::seasons._form', ['season' => null, 'name' => __('cold_seasons.usual_name', ['year' => Display::digits((string) $next)])])
                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div>
            </form>
        </section>
        <section class="card max-w-2xl">
            <h2 class="mb-1 text-lg font-semibold">{{ __('cold_seasons.rules') }}</h2>
            <form method="POST" action="{{ route('panel.cold_seasons.settings') }}" class="space-y-2" novalidate>
                @csrf @method('PUT')
                <x-form.checkbox name="rent_first" :label="__('cold_seasons.fields.rent_first')" :checked="$settings['rent_first'] === 1" :help="__('cold_seasons.help.rent_first')" />
                <x-form.checkbox name="notice" :label="__('cold_seasons.fields.notice')" :checked="$settings['notice'] === 1" />
                <x-form.number name="notice_days" :label="__('cold_seasons.fields.notice_days')" :value="$settings['notice_days']" :decimals="0" class="max-w-32" required />
                <button type="submit" class="btn-secondary mt-2">{{ __('ui.save') }}</button>
            </form>
        </section>
    @endif
</x-layouts.panel>
