{{-- M46.04 Paper and ink of a press (/panel/press_stock): what is there, what the open jobs still need, what is short. Needs $rows, $papers (without an item), $needs (paper id => sheets), $sees, $ream, $makes, $buys, $stocks. Added by hand (batch 29). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\PressStock\Support\PackQty; use App\Support\Access\Access; use App\Support\Display;
    $short = array_filter($rows, fn ($r) => $r['short'] > 0); $worth = array_sum(array_column($rows, 'value'));
@endphp
<x-layouts.panel :title="__('press_stock.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('press_stock.title') }}</h1>
        @if ($rows !== [])@allowed('service.press.stock.record')<a href="{{ route('panel.press_stock.uses.create') }}" class="btn-primary !py-3 text-base">{{ __('press_stock.use_button') }}</a>@endallowed @endif
    </div>
    @include('press_stock::partials.nav', ['at' => 'list'])
    @if ($short !== [])<p class="mb-3 max-w-3xl rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('press_stock.short_line', ['n' => Display::number(count($short))]) }}</p>@endif
    @if ($rows === [])<p class="card mb-4 max-w-3xl text-gray-600">{{ __('press_stock.none') }}</p>
    @else
        <ul class="card mb-4 max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($rows as $r)
                @php $item = $r['item']; @endphp
                <li class="px-4 py-3">
                    <div class="flex items-start justify-between gap-3"><span class="min-w-0"><span class="block break-words font-medium">{{ $item->name }}</span><span class="block text-xs text-gray-600">{{ __('press_stock.kinds.'.$r['kind']) }}@if (PackQty::pack($item) > 0) · {{ __('press_stock.pack_line', ['pack' => $item->packSymbol(), 'n' => Display::quantity($item->pack_factor), 'unit' => $item->unitSymbol()]) }}@endif</span></span>
                        <span class="shrink-0 text-right"><span @class(['block font-semibold tabular-nums', 'text-red-700' => $r['now'] <= 0 || $r['low']])>{{ PackQty::text($item, $r['now']) }}</span>@if ($r['low'])<span class="block text-xs font-medium text-red-700">{{ __('press_stock.low') }}</span>@endif @if ($sees && $r['value'] !== 0)<span class="block text-sm tabular-nums text-gray-600">{{ Money::signed($r['value']) }}</span>@endif</span></div>
                    @if ($r['need'] > 0)<p class="mt-1 text-sm">{{ __('press_stock.need', ['qty' => PackQty::text($item, $r['need'])]) }}@if ($r['short'] > 0) <strong class="text-amber-800">{{ __('press_stock.short', ['qty' => PackQty::text($item, $r['short'])]) }}</strong>@endif</p>@endif
                    @if (! $item->isArchived())
                        <p class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                            @if ($buys)<a href="{{ route('panel.purchases.create', ['item' => $item->getKey()]) }}" class="underline">{{ __('press_stock.buy') }}</a>@endif
                            @if ($stocks)@allowed('core.inventory.stock.opening')<a href="{{ route('panel.stock.opening_create', ['item' => $item->getKey()]) }}" class="underline">{{ __('press_stock.opening') }}</a>@endallowed
                                @allowed('core.inventory.stock.adjust')<a href="{{ route('panel.stock.move_create', ['kind' => 'count', 'item' => $item->getKey()]) }}" class="underline">{{ __('press_stock.count') }}</a>@endallowed
                                @allowed('core.inventory.stock.view')<a href="{{ route('panel.stock.card', $item) }}" class="underline">{{ __('press_stock.card') }}</a>@endallowed @endif
                        </p>
                    @endif
                </li>
            @endforeach
        </ul>
        @if ($sees)<p class="mb-4 max-w-3xl text-right font-semibold">{{ __('press_stock.worth') }}: <span class="tabular-nums">{{ Money::signed($worth) }}</span></p>@endif
    @endif
    @if ($papers->isNotEmpty())
        <section class="card mb-4 max-w-3xl" aria-labelledby="new-papers"><h2 id="new-papers" class="font-semibold">{{ __('press_stock.papers.title') }}</h2><p class="help">{{ __($makes ? 'press_stock.papers.help' : 'press_stock.papers.who') }}</p>
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach ($papers as $paper)
                    @php $id = (string) $paper->getKey(); $mine = old('paper_id') === $id; @endphp
                    <li class="py-3"><p class="font-medium">{{ $paper->label() }}</p>@if (($needs[$id] ?? 0) > 0)<p class="text-sm">{{ __('press_stock.need', ['qty' => __('press_rates.sheets', ['n' => Display::number($needs[$id])])]) }}</p>@endif
                        @if ($makes)
                            <form method="POST" action="{{ route('panel.press_stock.paper') }}" class="mt-2 flex flex-wrap items-end gap-3" novalidate>@csrf<input type="hidden" name="paper_id" value="{{ $id }}">
                                <div><label for="ream_{{ $id }}" class="label">{{ __('press_stock.fields.ream') }}</label><input type="text" id="ream_{{ $id }}" name="ream" value="{{ $mine ? old('ream') : Display::number($ream) }}" inputmode="numeric" autocomplete="off" class="input !w-24">@if ($mine)@error('ream')<p class="error">{{ $message }}</p>@enderror @endif</div>
                                <div><label for="low_{{ $id }}" class="label">{{ __('press_stock.fields.low_reams') }}</label><input type="text" id="low_{{ $id }}" name="low" value="{{ $mine ? old('low') : '' }}" inputmode="numeric" autocomplete="off" class="input !w-24">@if ($mine)@error('low')<p class="error">{{ $message }}</p>@enderror @endif</div>
                                <button type="submit" class="btn-secondary">{{ __('press_stock.papers.make') }}</button>@if ($mine)@error('name')<p class="error w-full">{{ $message }}</p>@enderror @endif
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @if ($makes)<p class="mb-4 flex flex-wrap gap-2"><a href="{{ route('panel.press_stock.goods.create') }}" class="btn-secondary">+ {{ __('press_stock.good.title') }}</a>@allowed('service.press.rate.manage')<a href="{{ route('panel.press_papers.create') }}" class="btn-secondary">+ {{ __('press_stock.papers.new') }}</a>@endallowed</p>@endif
</x-layouts.panel>
