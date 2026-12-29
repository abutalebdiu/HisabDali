{{-- M66.04 What can go back to one publisher and how many go. Needs $party, $offer (ReturnOffer), $key, $soon (days that count as near). Written by hand (batch 40). --}}
@php use App\Modules\BookSeasons\Support\ReturnOffer; use App\Support\Display; use Carbon\CarbonImmutable; $date = fn (string $d) => Display::date(CarbonImmutable::parse($d)); @endphp
<x-layouts.panel :title="__('publisher_returns.new')">
    <a href="{{ route('panel.publisher_returns.create') }}" class="btn-link !px-0">← {{ __('publisher_returns.who') }}</a>
    <h1 class="mt-1 text-xl font-semibold">{{ __('publisher_returns.to', ['name' => $party->name]) }}</h1>
    <p class="mb-3 text-sm text-gray-600">@include('book_seasons::partials.terms', ['term' => $offer->terms]) @allowed('commerce.book_shop.season.manage')<a href="{{ route('panel.publisher_returns.terms.edit', $party->id) }}" class="text-emerald-700 underline">{{ __('publisher_returns.terms.edit') }}</a>@endallowed</p>
    @if ($offer->goods === [])<p class="card mb-3 max-w-2xl text-gray-600">{{ __('publisher_returns.nothing_there') }}</p>@else
    <form method="POST" action="{{ route('panel.publisher_returns.check') }}" class="max-w-3xl" novalidate>@csrf
        <input type="hidden" name="supplier" value="{{ $party->id }}"><input type="hidden" name="form_key" value="{{ $key }}">
        <div class="card mb-3 grid gap-4 sm:grid-cols-2"><x-form.date name="returned_on" :label="__('publisher_returns.fields.returned_on')" :value="$offer->day" required /><x-form.text name="note" :label="__('publisher_returns.fields.note')" maxlength="300" /></div>
        @error('qty')<p class="error mb-2">{{ $message }}</p>@enderror
        @foreach ([false, true] as $late)
            @php $goods = array_filter($offer->goods, fn (array $g) => $late ? $g['in_time'] === 0 : $g['in_time'] > 0); @endphp
            @if ($goods !== [])
                <section @class(['card mb-3 !py-1', 'border-amber-300' => $late])>
                    @if ($late)<h2 class="pt-3 font-semibold text-amber-900">{{ __('publisher_returns.late_title') }}</h2><p class="help">{{ __('publisher_returns.late_help') }}</p>@endif
                    <ul class="divide-y divide-gray-100">@foreach ($goods as $id => $g)
                        <li class="flex flex-wrap items-start justify-between gap-3 py-3">
                            <div class="min-w-0 flex-1"><p class="font-medium">{{ $g['item']->name }}</p>@if ($g['good'] && $g['good']->what() !== '')<p class="text-xs text-gray-600">{{ $g['good']->what() }}</p>@endif
                                <p class="text-sm">{{ __('publisher_returns.can', ['n' => ReturnOffer::text($late ? $g['late'] : $g['in_time'], $g['item']), 'have' => ReturnOffer::text($g['have'], $g['item'])]) }}@if (! $late && $g['late'] > 0) <span class="text-amber-800">{{ __('publisher_returns.also_late', ['n' => ReturnOffer::text($g['late'], $g['item'])]) }}</span>@endif</p>
                                @if (! $late && $g['soonest'] !== null && $g['soonest'] <= $soon)<p class="text-xs text-amber-800">{{ $g['soonest'] === 0 ? __('publisher_returns.last_day') : __('publisher_returns.soon', ['n' => Display::number($g['soonest'])]) }}</p>@endif
                                <details class="text-xs text-gray-600"><summary class="cursor-pointer text-emerald-700">{{ __('publisher_returns.bought_when') }}</summary>@foreach ($g['parts'] as $part)<span @class(['block', 'text-amber-800' => $part['late']])>{{ __('publisher_returns.part', ['day' => $date($part['day']), 'n' => ReturnOffer::text($part['left'], $g['item'])]) }}@if ($part['last_day']) · {{ $part['late'] ? __('publisher_returns.over_since', ['day' => $date($part['last_day'])]) : __('publisher_returns.days_left', ['n' => Display::number($part['days_left'])]) }}@endif</span>@endforeach</details>
                            </div>
                            <div class="w-28"><x-form.number :name="'qty['.$id.']'" :label="__('publisher_returns.fields.qty')" :decimals="0" /></div>
                        </li>
                    @endforeach</ul>
                </section>
            @endif
        @endforeach
        <button type="submit" class="btn-primary">{{ __('publisher_returns.look') }}</button>
    </form>
    @endif
    <p class="mt-4 max-w-2xl text-sm text-gray-600">{{ __('publisher_returns.not_here') }} @allowed('core.inventory.stock.view')<a href="{{ route('panel.stock.index') }}" class="text-emerald-700 underline">{{ __('publisher_returns.stock_link') }}</a>@endallowed</p>
</x-layouts.panel>
