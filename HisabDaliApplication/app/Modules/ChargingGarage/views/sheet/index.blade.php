{{--
    M40.04 The list of one night (/panel/charging?night=…): the vehicles that
    come every night, each with one press: paid, on account, did not come; or
    several ticked and one press for all. What is written stands below. Made
    for one hand on a phone, works without javascript. Needs $night, $today,
    $open (list of rows, Sheet) and $isOpen, $written, $sums, $accounts, $any,
    $before, $unbilled, $lock, $backDays. Added by hand (batch 26).
--}}
@php
    use App\Modules\Budgets\Support\Months; use App\Modules\ChargingGarage\Models\ChargingRate; use App\Modules\ChargingGarage\Support\Words; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use App\Support\TickBox; use Illuminate\Support\Carbon;
    $date = Carbon::parse($night);
    $go = fn (string $d) => route('panel.charging.index', ['night' => $d]);
    $may = $isOpen && Access::allows('transport.charging.log.create');
    $setup = Access::allows('transport.charging.setup.manage');
    $picked = TickBox::picked('picked');
    $noPrice = collect($open)->contains(fn ($r) => in_array($r['way'], [ChargingRate::CHARGE, ChargingRate::UNIT], true) && $r['price'] === null);
@endphp
<x-layouts.panel :title="__('charging.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('charging.title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('charging.intro') }}</p></div>
        @if ($may)<a href="{{ route('panel.charging.create', ['night' => $night]) }}" class="btn-secondary !py-3">+ {{ __('charging.other_vehicle') }}</a>@endif
    </div>
    @include('charging_garage::partials.nav', ['at' => 'index'])

    <form method="GET" action="{{ route('panel.charging.index') }}" class="card mb-3 flex flex-wrap items-end gap-2 !p-3">
        <a href="{{ $go($date->copy()->subDay()->toDateString()) }}" class="btn-secondary" aria-label="{{ __('charging.night_before') }}">←</a>
        <div class="min-w-0 flex-1 sm:flex-none"><label for="night_day" class="label">{{ __('charging.fields.night') }}</label><input type="date" id="night_day" name="night" value="{{ $night }}" max="{{ $today }}" class="input"></div>
        @if ($night < $today)<a href="{{ $go($date->copy()->addDay()->toDateString()) }}" class="btn-secondary" aria-label="{{ __('charging.night_after') }}">→</a>@endif
        <button type="submit" class="btn-secondary">{{ __('charging.show') }}</button>
        <p class="basis-full text-xs text-gray-500">{{ __('charging.night_words', ['from' => Display::date($date), 'to' => Display::date($date->copy()->addDay())]) }}</p>
    </form>

    @if (! $isOpen)<p class="card mb-3 text-sm text-gray-700">{{ $lock !== null && $night <= $lock ? __('charging.errors.locked', ['date' => Display::date(Carbon::parse($lock))]) : __('charging.errors.too_old', ['days' => Display::number($backDays)]) }}</p>@endif
    @if ($unbilled > 0)<a href="{{ route('panel.charging.bills', ['month' => $before]) }}" class="card mb-3 block border-amber-200 bg-amber-50 !py-3 text-sm text-amber-900 hover:underline">{{ trans_choice('charging.unbilled', $unbilled, ['count' => Display::number($unbilled), 'month' => Months::label($before)]) }} →</a>@endif
    @if ($noPrice && $setup)<a href="{{ route('panel.charging.rates') }}" class="card mb-3 block border-amber-200 bg-amber-50 !py-3 text-sm text-amber-900 hover:underline">{{ __('charging.price_missing') }} →</a>@endif
    @foreach (['picked', 'night', 'form'] as $field)@error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach

    <dl class="mb-3 grid grid-cols-3 gap-2 text-sm">
        <div class="card !p-3"><dt class="text-gray-600">{{ __('charging.figures.charged') }}</dt><dd class="text-base font-semibold sm:text-xl">{{ Display::number($sums['charged']) }}</dd>@if ($sums['units'] > 0)<dd class="text-xs text-gray-500">{{ Words::milli($sums['units']) }}</dd>@endif</div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('charging.figures.paid') }}</dt><dd class="text-base font-semibold text-emerald-700 sm:text-xl">{{ Money::show($sums['paid']) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('charging.figures.due') }}</dt><dd class="text-base font-semibold text-amber-800 sm:text-xl">{{ Money::show($sums['due']) }}</dd></div>
    </dl>

    @if (! $any)
        <div class="card text-gray-600"><p>{{ __('charging.no_vehicle') }}</p>@if ($setup)<p class="mt-3"><a href="{{ route('panel.charging.vehicles.create') }}" class="btn-primary">+ {{ __('charging_vehicles.new') }}</a></p>@endif</div>
    @elseif ($open !== [])
        <form method="POST" action="{{ route('panel.charging.store') }}" novalidate id="night-list">
            @csrf
            <input type="hidden" name="night" value="{{ $night }}">
            {{-- Enter in a box presses this one: it only asks what to do. --}}
            <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">{{ __('charging.save') }}</button>
            {{ TickBox::mark('picked') }}
            <h2 class="mb-2 font-semibold">{{ __('charging.not_written', ['count' => Display::number(count($open))]) }}</h2>
            <ul class="card divide-y divide-gray-100 p-0">
                @foreach ($open as $r)
                    @php $v = $r['vehicle']; $id = (string) $v->id; $bad = $errors->first('rows.'.$id); $billed = in_array($r['way'], [ChargingRate::CHARGE, ChargingRate::UNIT], true); @endphp
                    <li id="v-{{ $id }}" @class(['scroll-mt-4 px-3 py-3 sm:px-4', 'bg-rose-50' => $bad])>
                        <div class="flex items-start gap-3">
                            @if ($may)<input type="checkbox" name="picked[]" value="{{ $id }}" class="mt-0.5 h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" aria-label="{{ $v->name }}" @checked(in_array($id, $picked, true)) data-pick>@endif
                            <div class="min-w-0 flex-1"><a href="{{ route('panel.charging.vehicles.show', $v) }}" class="font-medium hover:underline">{{ $v->name }}</a>
                                <p class="text-xs text-gray-600">{{ $v->isOwn() ? __('charging_vehicles.own') : $v->party?->name }}@if ($r['owes'] > 0) · <span class="text-amber-800">{{ __('charging.owes', ['amount' => Money::show($r['owes'])]) }}</span>@endif</p></div>
                            <div class="shrink-0 text-right text-sm">@if ($billed)<span class="font-semibold">{{ $r['price'] === null ? __('charging.no_price') : __('charging.per.'.$r['way'], ['amount' => Money::show($r['price'])]) }}</span>@if ($r['night'] > 0)<span class="block text-xs text-gray-500">+ {{ __('charging.per.night', ['amount' => Money::show($r['night'])]) }}</span>@endif
                                @else<span class="text-xs text-gray-600">{{ __('charging.no_sum.'.$r['way']) }}</span>@endif</div>
                        </div>
                        @if ($may)
                            @if ($r['way'] === ChargingRate::UNIT)
                                <div class="mt-2 grid grid-cols-2 gap-2">@foreach (['before', 'after'] as $f)<label class="text-xs text-gray-600">{{ __('charging.fields.'.$f) }}<input type="text" name="rows[{{ $id }}][{{ $f }}]" value="{{ old("rows.{$id}.{$f}", $f === 'before' && $r['last'] !== null ? Display::quantity($r['last']) : '') }}" inputmode="decimal" autocomplete="off" class="input mt-0.5"></label>@endforeach</div>
                            @endif
                            <div class="mt-2 flex flex-wrap gap-2 text-sm">
                                @if ($billed)
                                    <button type="submit" name="do" value="{{ $id }}:now" class="btn-primary flex-1 !px-3 sm:flex-none">{{ __('charging.do.now') }}</button>
                                    <button type="submit" name="do" value="{{ $id }}:credit" class="btn-secondary flex-1 !px-3 sm:flex-none">{{ __('charging.do.credit') }}</button>
                                @else<button type="submit" name="do" value="{{ $id }}:now" class="btn-primary flex-1 !px-3 sm:flex-none">{{ __('charging.do.charged') }}</button>@endif
                                <button type="submit" name="do" value="{{ $id }}:absent" class="btn-secondary !px-3">{{ __('charging.do.absent') }}</button>
                                <a href="{{ route('panel.charging.create', ['night' => $night, 'vehicle' => $id]) }}" class="btn-link !px-1">{{ __('charging.do.more') }}</a>
                            </div>
                        @endif
                        @if ($bad)<p class="error" role="alert">{{ $bad }}</p>@endif
                    </li>
                @endforeach
            </ul>
            @if ($may)
                <div class="card sticky bottom-2 mt-3 space-y-2 !p-3 shadow-lg">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm"><span class="font-medium">{{ __('charging.all_ticked') }}</span><label class="flex items-center gap-2" data-every hidden><input type="checkbox" class="h-5 w-5"> {{ __('charging.tick_every') }}</label>
                        @if (count($accounts) > 1)<label class="flex items-center gap-2">{{ __('charging.fields.account_id') }}<select name="account_id" class="input !w-auto max-w-[10rem] !py-1 text-sm">@foreach ($accounts as $key => $label)<option value="{{ $key }}" @selected(old('account_id') === (string) $key)>{{ $label }}</option>@endforeach</select></label>@endif</div>
                    <div class="flex gap-2 text-sm"><button type="submit" name="all" value="now" class="btn-primary flex-1 !px-2 py-3 sm:flex-none sm:!px-6">{{ __('charging.do.now') }}</button><button type="submit" name="all" value="credit" class="btn-secondary flex-1 !px-2 sm:flex-none sm:!px-6">{{ __('charging.do.credit') }}</button><button type="submit" name="all" value="absent" class="btn-secondary !px-2 sm:!px-6">{{ __('charging.do.absent') }}</button></div>
                </div>
            @endif
        </form>
    @endif

    @if ($written->isNotEmpty())
        <section id="written" class="card mt-4 scroll-mt-4" aria-labelledby="written-title"><h2 id="written-title" class="font-semibold">{{ __('charging.written', ['count' => Display::number($written->count())]) }}</h2>
            <ul class="divide-y divide-gray-100">@foreach ($written as $log)@include('charging_garage::partials.row')@endforeach</ul></section>
    @endif

    <aside class="card mt-4 border-sky-200 bg-sky-50 text-sm text-sky-900" aria-labelledby="safety-title"><h2 id="safety-title" class="font-semibold">{{ __('charging.safety.title') }}</h2><p class="mt-1">{{ __('charging.safety.text') }}</p></aside>

    @if ($may && $open !== [])
        <script>
            (() => {
                const form = document.getElementById('night-list'), every = form.querySelector('[data-every]');
                every.hidden = false;
                every.querySelector('input').addEventListener('change', (e) => form.querySelectorAll('[data-pick]').forEach((b) => { b.checked = e.target.checked; }));
                let sent = false;
                form.addEventListener('submit', (e) => { if (sent) { e.preventDefault(); } sent = true; });
                window.addEventListener('pageshow', () => { sent = false; });
            })();
        </script>
    @endif
</x-layouts.panel>
