{{-- M61.03 One season: the rent of a sack by goods, and its days. Needs $season (with rates), $farmers, $mayManage, $ceilings (words by rate id). Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="$season->name">
    <a href="{{ route('panel.cold_seasons.index') }}" class="btn-link !px-0">← {{ __('cold_seasons.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $season->name }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __('cold_seasons.days', ['from' => Display::date($season->starts_on), 'to' => Display::date($season->ends_on)]) }}@if ($season->note) · {{ $season->note }}@endif</p>

    <h2 class="mb-2 text-lg font-semibold">{{ __('cold_seasons.rates') }}</h2>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('cold_seasons.help.rates') }}</p>
    @if ($season->rates->isEmpty())
        <p class="card mb-4 max-w-2xl text-amber-900">{{ __('cold_seasons.no_rate') }}</p>
    @else
        <ul class="card mb-4 max-w-2xl divide-y divide-gray-100 !py-1">
            @foreach ($season->rates as $rate)
                <li class="py-2.5">
                    <div class="flex items-center justify-between gap-3">
                        <span class="min-w-0"><span class="font-medium">{{ $rate->goods }}</span>@if ($rate->sack_kilos) <span class="text-sm text-gray-600">{{ __('cold_seasons.of_kilos', ['n' => Display::number($rate->sack_kilos)]) }}</span>@endif
                            @if ($rate->party_id)<span class="block text-sm text-gray-600">{{ __('cold_seasons.only_for', ['name' => $rate->party?->name]) }}</span>@endif</span>
                        <span class="flex shrink-0 items-center gap-3"><span class="font-semibold">{{ Money::show($rate->rent_paisa) }}</span>
                            @if ($mayManage)<form method="POST" action="{{ route('panel.cold_seasons.rates.destroy', [$season, $rate]) }}">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-sm" aria-label="{{ __('cold_seasons.drop_rate', ['goods' => $rate->goods]) }}">{{ __('ui.delete') }}</button></form>@endif</span>
                    </div>
                    @isset($ceilings[(string) $rate->getKey()])<p class="mt-1 text-sm text-gray-700" role="note">{{ $ceilings[(string) $rate->getKey()] }}</p>@endisset
                </li>
            @endforeach
        </ul>
    @endif

    @if ($mayManage)
        <section class="card mb-6 max-w-2xl">
            <h3 class="mb-3 font-semibold">{{ __('cold_seasons.new_rate') }}</h3>
            <form method="POST" action="{{ route('panel.cold_seasons.rates.store', $season) }}" class="grid gap-4 sm:grid-cols-2" novalidate>
                @csrf
                <x-form.text name="goods" :label="__('cold_seasons.fields.goods')" :value="$season->rates->isEmpty() ? __('cold_lots.potato') : null" maxlength="80" required />
                <x-form.number name="sack_kilos" :label="__('cold_seasons.fields.sack_kilos')" :decimals="0" :help="__('cold_seasons.help.sack_kilos')" />
                <x-form.number name="rent" :label="__('cold_seasons.fields.rent')" class="text-lg" required />
                <x-form.select name="party_id" :label="__('cold_seasons.fields.party_id')" :options="['' => __('cold_seasons.everybody')] + $farmers" />
                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div>
            </form>
        </section>
        <details class="card max-w-2xl" @if ($errors->hasAny(['name', 'starts_on', 'ends_on', 'note'])) open @endif>
            <summary class="cursor-pointer font-semibold">{{ __('cold_seasons.change') }}</summary>
            <form method="POST" action="{{ route('panel.cold_seasons.update', $season) }}" class="mt-3 grid gap-4 sm:grid-cols-2" novalidate>
                @csrf @method('PUT')
                @include('cold_rooms::seasons._form', ['name' => ''])
                <div class="sm:col-span-2"><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></div>
            </form>
            <form method="POST" action="{{ route('panel.cold_seasons.destroy', $season) }}" class="mt-4">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-sm text-red-700">{{ __('cold_seasons.drop') }}</button></form>
        </details>
    @endif
</x-layouts.panel>
