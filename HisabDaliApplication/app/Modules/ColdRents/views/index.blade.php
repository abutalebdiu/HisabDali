{{-- M61.03 Rent of the sacks: each farmer of a season, and the bill of the season. Needs $season, $seasons, $q, $rows, $sums, $over (days after the last day), $waits, $noRate, $mayManage, $today, $formKey. Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('cold_rents.title')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('cold_rents.title') }}</h1>
    @include('cold_lots::partials.nav', ['at' => 'rents'])
    @include('cold_rents::partials.ways', ['on' => 'index'])
    @if ($season === null)
        <p class="card max-w-2xl text-gray-600">{{ __('cold_rents.no_season') }} @allowed('agri.rice_mill.storage.view')<a href="{{ route('panel.cold_seasons.index') }}" class="underline">{{ __('cold_seasons.title') }}</a>@endallowed</p>
    @else
        <form method="GET" action="{{ route('panel.cold_rents.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
            <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('cold_rents.search') }}" class="input max-w-xs" aria-label="{{ __('cold_rents.search') }}">
            @if (count($seasons) > 1)<select name="season" class="input max-w-44" aria-label="{{ __('cold_seasons.singular') }}">@foreach ($seasons as $id => $name)<option value="{{ $id }}" @selected($season->getKey() === $id)>{{ $name }}</option>@endforeach</select>@endif
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
        <section class="card mb-4">
            <h2 class="mb-2 font-semibold">{{ $season->name }}, {{ __('cold_lots.until', ['day' => Display::date($season->ends_on)]) }}</h2>
            <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                <div><dt class="text-gray-600">{{ __('cold_rents.columns.left') }}</dt><dd class="text-lg font-semibold">{{ Display::number($sums['left']) }}</dd></div>
                @foreach (['billed', 'paid', 'owed'] as $k)<div><dt class="text-gray-600">{{ __('cold_rents.columns.'.$k) }}</dt><dd class="text-lg font-semibold">{{ Money::show($sums[$k]) }}</dd></div>@endforeach
            </dl>
            @if ($over > 0 && $sums['left'] > 0)<p class="mt-3 text-amber-900" role="note">{{ __('cold_rents.over', ['n' => Display::number($sums['left']), 'd' => Display::number($over)]) }}</p>@endif
            @if ($noRate > 0)<p class="mt-2 text-sm text-amber-900">{{ __('cold_rents.no_rate', ['n' => Display::number($noRate)]) }}</p>@endif
        </section>
        @if ($mayManage && $waits > 0)
            <form method="POST" action="{{ route('panel.cold_rents.bill') }}" class="card mb-4 max-w-2xl space-y-3" novalidate onsubmit="return confirm(@js(__('cold_rents.sure', ['n' => Display::number($waits)])))">
                @csrf
                <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="season_id" value="{{ $season->getKey() }}">
                <h2 class="font-semibold">{{ __('cold_rents.season_bill') }}</h2>
                <p class="text-sm text-gray-700">{{ __('cold_rents.help.season_bill', ['n' => Display::number($waits), 'sum' => Money::show($sums['open_paisa'])]) }}</p>
                <div class="flex flex-wrap items-end gap-3"><x-form.date name="day" :label="__('cold_rents.fields.day')" :value="$today" :max="$today" required /><button type="submit" class="btn-primary">{{ __('cold_rents.make_bill') }}</button></div>
            </form>
        @endif
        @if ($rows === [])<p class="card text-gray-600">{{ $q === '' ? __('cold_lots.none') : __('ui.no_match') }}</p>@else
            <ul class="space-y-3">
                @foreach ($rows as $r)
                    <li class="card">
                        <div class="flex flex-wrap items-start justify-between gap-2">@if (\App\Support\Access\Access::allows('agri.rice_mill.storage.view'))<a href="{{ route('panel.cold_lots.farmer', $r['party_id']) }}" class="text-lg font-semibold underline decoration-gray-300">{{ $r['name'] }}</a>@else<span class="text-lg font-semibold">{{ $r['name'] }}</span>@endif
                            @if ($r['owed'] > 0)<span class="font-semibold text-amber-900">{{ __('cold_rents.owes', ['n' => Money::show($r['owed'])]) }}</span>@elseif ($r['billed'] > 0)<span class="text-sm text-emerald-800">{{ __('cold_rents.even') }}</span>@endif</div>
                        <p class="text-sm text-gray-600">{{ __('cold_lots.in_out', ['in' => Display::number($r['in']), 'out' => Display::number($r['out'])]) }} · {{ __('cold_lots.left_n', ['n' => Display::number($r['left'])]) }}@if ($r['off'] > 0) · {{ __('cold_lots.off_n', ['n' => Display::number($r['off'])]) }}@endif</p>
                        <p class="text-sm">{{ __('cold_rents.columns.all_paisa') }} {{ Money::show($r['all_paisa']) }}, {{ __('cold_rents.columns.billed') }} {{ Money::show($r['billed']) }}, {{ __('cold_rents.columns.paid') }} {{ Money::show($r['paid']) }}@if ($r['free'] > 0), {{ __('cold_rents.columns.free') }} {{ Money::show($r['free']) }}@endif</p>
                        @if ($r['open_paisa'] > 0 || $r['owed'] > 0)
                            <div class="mt-2 flex flex-wrap gap-2">
                                @if ($r['owed'] > 0)@allowed('core.sales.collection.create')<a href="{{ route('panel.collections.create', ['party' => $r['party_id']]) }}" class="btn-primary !px-3 !py-1.5">{{ __('cold_rents.collect') }}</a>@endallowed @endif
                                @if ($mayManage && $r['open_paisa'] > 0)<form method="POST" action="{{ route('panel.cold_rents.bill') }}">@csrf<input type="hidden" name="form_key" value="{{ $formKey }}"><input type="hidden" name="season_id" value="{{ $season->getKey() }}"><input type="hidden" name="party_id" value="{{ $r['party_id'] }}"><input type="hidden" name="day" value="{{ $today }}"><button type="submit" class="btn-secondary !px-3 !py-1.5">{{ __('cold_rents.bill_one', ['n' => Display::number($r['open_sacks'])]) }}</button></form>@endif
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($sums['owed'] > 0)@allowed('core.party.reminder.create')<p class="mt-4 text-sm"><a href="{{ route('panel.parties.reminder_create') }}" class="underline">{{ __('cold_rents.remind') }}</a></p>@endallowed @endif
        @endif
    @endif
</x-layouts.panel>
