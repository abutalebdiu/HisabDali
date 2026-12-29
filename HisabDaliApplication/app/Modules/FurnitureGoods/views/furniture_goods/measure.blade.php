{{-- M71.02 "কাঠ মাপা": rows of logs or planks to cubic feet, and earlier papers. Works without javascript ("হিসাব দেখুন"); with it the sum stands beside the row at once. Needs $kind, $reckoned (Tallies::reckon or null), $today, $items, $suppliers, $mayWrite, $formKey, $count, $papers. Added by hand (batch 42). --}}
@php use App\Modules\Stock\Support\Num; use App\Support\Access\Access; use App\Support\Display; $q = fn (int $milli) => Display::quantity(Num::format($milli, 3)); $boxes = $kind === 'log' ? ['length', 'girth', 'pieces'] : ['length', 'width', 'thick', 'pieces']; $seesNames = Access::allows('core.party.party.view'); @endphp
<x-layouts.panel :title="__('furniture_goods.measure.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('furniture_goods.measure.title') }}</h1>
    @include('furniture_goods::partials.nav', ['at' => 'measure'])

    @if ($mayWrite)
        <nav class="mb-3 flex gap-2" aria-label="{{ __('furniture_goods.measure.which') }}">@foreach (['log', 'plank'] as $k)<a href="{{ route('panel.furniture_goods.measure', ['kind' => $k]) }}" @if ($kind === $k) aria-current="true" @endif @class(['rounded-lg border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $kind === $k, 'border-gray-200 bg-white' => $kind !== $k])>{{ __('furniture_goods.measure.'.$k) }}</a>@endforeach</nav>
        <form method="POST" action="{{ route('panel.furniture_goods.measure.store') }}" class="max-w-3xl space-y-4" novalidate data-wood="{{ $kind }}">@csrf
            <input type="hidden" name="form_key" value="{{ $formKey }}"><input type="hidden" name="kind" value="{{ $kind }}">
            <section class="card space-y-3">
                <p class="text-sm text-gray-600">{{ __('furniture_goods.measure.way') }}</p>
                @error('rows')<p class="error">{{ $message }}</p>@enderror
                @for ($i = 0; $i < $count; $i++)
                    <fieldset class="border-b border-gray-100 pb-3" data-wood-row><legend class="mb-1 flex w-full justify-between text-sm text-gray-600"><span>{{ __('furniture_goods.measure.row', ['n' => Display::digits((string) ($i + 1))]) }}</span></legend>
                        <div @class(['grid grid-cols-2 gap-2', 'sm:grid-cols-3' => $kind === 'log', 'sm:grid-cols-4' => $kind !== 'log'])>
                            @foreach ($boxes as $box)<x-form.text :name="'rows['.$i.']['.$box.']'" :label="__('furniture_goods.measure.'.$box)" maxlength="30" autocomplete="off" :inputmode="$box === 'pieces' ? 'numeric' : 'text'" :data-m="$box" />@endforeach
                        </div>
                        <p class="mt-1 text-right font-semibold"><span data-wood-cft>{{ isset($reckoned['rows'][$i]) ? $q($reckoned['rows'][$i]['cft']) : '' }}</span>@if (isset($reckoned['rows'][$i])) <span class="text-sm font-normal text-gray-600">{{ __('furniture_goods.measure.cft') }}</span>@endif</p></fieldset>
                @endfor
                <p id="total" class="flex justify-between gap-3 text-lg font-semibold"><span>{{ __('furniture_goods.measure.total') }}</span><span data-wood-total>{{ $reckoned === null ? '' : __('furniture_goods.measure.total_line', ['pieces' => Display::digits((string) $reckoned['pieces']), 'cft' => $q($reckoned['cft'])]) }}</span></p>
                <button type="submit" name="look" value="1" class="btn-secondary">{{ __('furniture_goods.measure.look') }}</button>
                <p class="help">{{ __('furniture_goods.measure.more') }}</p>
            </section>
            <section class="card space-y-4"><h2 class="font-semibold">{{ __('furniture_goods.measure.keep') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.date name="day" :label="__('furniture_goods.fields.day')" :value="$today" :max="$today" required />
                    <x-form.select name="item_id" :label="__('furniture_goods.measure.item')" :options="$items" />
                    @if ($seesNames && $suppliers !== [])<x-form.select name="party_id" :label="__('furniture_goods.fields.party_id')" :options="$suppliers" />@endif
                    <x-form.text name="from_words" :label="$seesNames && $suppliers !== [] ? __('furniture_goods.fields.from_words') : __('furniture_goods.fields.party_id')" maxlength="120" />
                </div>
                <x-form.text name="note" :label="__('furniture_goods.fields.note')" maxlength="200" />
                <button type="submit" class="btn-primary">{{ __('furniture_goods.measure.save') }}</button>
            </section>
        </form>
        @include('furniture_goods::partials.reckon')
    @endif
    <p class="help mt-3 max-w-3xl">{{ __('furniture_goods.measure.rule.'.$kind) }} {{ __('furniture_goods.measure.source') }}</p>

    <h2 class="mb-2 mt-6 font-semibold">{{ __('furniture_goods.measure.papers') }}</h2>
    @if ($papers->isEmpty())<p class="card max-w-3xl text-sm text-gray-600">{{ __('furniture_goods.measure.none') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($papers as $p)<li><a class="flex justify-between gap-3 px-4 py-3 hover:bg-gray-50" href="{{ route('panel.furniture_goods.tally', $p) }}"><span><span class="font-medium">{{ Display::date($p->day) }}</span><span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([__('furniture_goods.measure.'.$p->kind), $p->item?->name, $seesNames || $p->party_id === null ? ($p->party?->name ?? $p->from_words) : null])) }}</span></span><span class="shrink-0 text-right font-semibold">{{ Display::quantity($p->total_cft) }} <span class="text-sm font-normal text-gray-600">{{ __('furniture_goods.measure.cft') }}</span></span></a></li>@endforeach</ul>
        <div class="mt-3">{{ $papers->links() }}</div>
    @endif
</x-layouts.panel>
