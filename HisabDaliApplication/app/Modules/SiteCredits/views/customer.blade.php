{{-- M64.02 One customer: all sites, what is for no site, everything by day. Needs $party, $of, $rows, $names, $untied, $loose, $open, $mayManage, $maySms, $message, $formats. Written by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $self = route('panel.site_credits.customer', $party->id); @endphp
<x-layouts.panel :title="$party->name">
    <a href="{{ route('panel.site_credits.index') }}" class="btn-link !px-0">← {{ __('site_credits.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $party->name }}</h1>
    <section class="card mb-4">
        <p><span class="text-gray-600">{{ __($of['owed'] < 0 ? 'site_credits.ahead' : 'site_credits.owed_all') }}</span> <span class="text-2xl font-semibold">{{ Money::show(abs($of['owed'])) }}</span></p>
        @if ($of['sites'] === [])<p class="mt-2 text-sm text-gray-600">{{ __('site_credits.no_sites') }}</p>@endif
        <ul class="mt-2 divide-y divide-gray-100 text-sm">
            @foreach ($of['sites'] as $r)<li><a href="{{ route('panel.site_credits.show', $r['site']->id) }}" class="flex items-baseline justify-between gap-3 py-2"><span class="underline decoration-gray-300">{{ $r['site']->name }}@unless ($r['site']->isOpen()) ({{ __('site_credits.is_closed') }})@endunless</span><span class="font-medium">{{ $r['of']['left'] < 0 ? __('site_credits.ahead').' ' : '' }}{{ Money::show(abs($r['of']['left'])) }}</span></a></li>@endforeach
            @if ($of['none'] !== 0 && $of['sites'] !== [])<li class="py-2 text-gray-700"><span class="flex justify-between gap-3"><span>{{ __('site_credits.none_site') }}</span><span>{{ $of['none'] < 0 ? __('site_credits.ahead').' ' : '' }}{{ Money::show(abs($of['none'])) }}</span></span><span class="block text-xs text-gray-600">{{ __('site_credits.none_help') }}</span></li>@endif
        </ul>
    </section>
    <div class="mb-4 flex flex-wrap gap-2 print:hidden">
        @if ($mayManage)<a href="{{ route('panel.customer_sites.create', ['party' => $party->id]) }}" class="btn-primary">+ {{ __('site_credits.add') }}</a>@endif
        @allowed('core.sales.collection.create')<a href="{{ route('panel.collections.create', ['party' => $party->id]) }}" class="btn-secondary">{{ __('site_credits.buttons.take_any') }}</a>@endallowed
        @if ($maySms && $of['owed'] > 0)<a href="{{ route('panel.dues_first.show', $party->id) }}" class="btn-secondary">{{ __('site_credits.buttons.remind') }}</a>@endif
    </div>
    @if ($loose !== [] && $open !== [])
        <section class="card mb-4 print:hidden"><h2 class="font-semibold">{{ __('site_credits.loose.title') }}</h2><p class="mb-2 text-sm text-gray-600">{{ __('site_credits.loose.help') }}</p>
            @foreach ($loose as $l)<form method="POST" action="{{ route('panel.site_credits.assign') }}" class="grid items-end gap-2 border-t border-gray-100 py-3 text-sm sm:grid-cols-3">@csrf<input type="hidden" name="money" value="{{ $l['voucher']->id }}"><span>{{ __('site_credits.loose.line', ['day' => Display::date($l['voucher']->voucher_date), 'number' => $l['voucher']->number, 'sum' => Money::show($l['free'])]) }}</span><x-form.select name="site_id" :id="'loose_'.$loop->index" :label="__('site_credits.site')" :options="$open" /><button type="submit" class="btn-secondary justify-center">{{ __('site_credits.loose.save') }}</button></form>@endforeach
            @error('money')<p class="error">{{ $message }}</p>@enderror</section>
    @endif
    @if ($untied->isNotEmpty() && $open !== [])
        <details class="card mb-4 print:hidden" @if ($errors->has('sales')) open @endif><summary class="cursor-pointer font-medium">{{ __('site_credits.untied.title', ['n' => Display::number($untied->count())]) }}</summary>
            <form method="POST" action="{{ route('panel.site_credits.tie') }}" class="mt-2 space-y-3">@csrf<p class="text-sm text-gray-600">{{ __('site_credits.untied.help') }}</p>
                <div>@foreach ($untied as $sale)<label class="flex items-center gap-2 py-1 text-sm"><input type="checkbox" name="sales[]" value="{{ $sale->id }}" class="h-5 w-5"> {{ Display::date($sale->voucher_date) }} · {{ $sale->number }} · {{ Money::show((int) $sale->total_paisa) }}</label>@endforeach</div>
                @error('sales')<p class="error">{{ $message }}</p>@enderror
                <x-form.select name="site_id" id="tie_site" :label="__('site_credits.site')" :options="$open" /><button type="submit" class="btn-secondary">{{ __('site_credits.untied.save') }}</button></form></details>
    @endif
    <h2 class="mb-2 text-lg font-semibold">{{ __('site_credits.history') }}</h2>
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => $self.'?export='.$f])
    @if ($rows === [])<p class="card text-gray-600">{{ __('site_credits.nothing_yet') }}</p>@else @include('site_credits::partials.rows') @include('site_credits::partials.copy', ['title' => __('site_credits.message.title'), 'text' => $message])@endif
</x-layouts.panel>
