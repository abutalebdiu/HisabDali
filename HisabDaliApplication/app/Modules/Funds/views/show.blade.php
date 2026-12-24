{{-- M48.05 One fund, or the general one: every entry with a running sum. Needs what FundController::show() gives. Added by hand (batch 30). --}}
@php use App\Modules\Funds\Support\Funds; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; $name = $fund?->name ?? __('funds.general'); $at = route('panel.funds.show', $fund ?? 'general'); @endphp
<x-layouts.panel :title="$name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.funds.index') }}" class="btn-link !px-0">← {{ __('funds.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $name }}</h1>
            <p @class(['text-2xl font-semibold tabular-nums', 'text-amber-800' => $now < 0])>{{ Money::signed($now) }}</p>
            @if ($fund?->kind === 'purpose')
                <dl class="mt-1 max-w-2xl space-y-1 text-sm">
                    @if ($fund->what_for)<div><dt class="text-gray-600">{{ __('funds.fields.what_for') }}</dt><dd class="whitespace-pre-line">{{ $fund->what_for }}</dd></div>@endif
                    @if ($donor)<div><dt class="inline text-gray-600">{{ __('funds.given_by') }}:</dt> <dd class="inline">{{ $donor->name }}</dd></div>@endif
                    @if ($fund->until_on)<div><dt class="inline text-gray-600">{{ __('funds.until_day') }}:</dt> <dd class="inline">{{ Display::date($fund->until_on) }}</dd></div>@endif
                </dl>
            @endif
            @if ($fund?->note)<p class="max-w-2xl whitespace-pre-line text-sm text-gray-700">{{ $fund->note }}</p>@endif
            @if ($fund && ! $fund->active)<p class="text-sm text-gray-600">{{ __('funds.is_away') }}</p>@endif</div>
        <div class="flex flex-wrap gap-2">@if ($fund)<a href="{{ route('panel.funds.statement', [$fund] + $period->query()) }}" class="btn-secondary">{{ __('funds.statement.title') }}</a>@endif
        @if ($may && ($fund === null || $fund->active))<a href="{{ route('panel.funds.move', array_filter([$fund === null || ! $fund->closed ? 'from' : 'to' => $fund?->getKey()])) }}" class="btn-secondary">{{ __('funds.nav.move') }}</a>@if ($fund)<a href="{{ route('panel.funds.edit', $fund) }}" class="btn-secondary">{{ __('ui.edit') }}</a>@endif @endif</div>
    </div>
    @if ($fund?->isOver($today) && $now > 0)<p class="card mb-3 max-w-3xl !border-amber-300 bg-amber-50 text-sm text-amber-900" role="status">{{ __('funds.time_over', ['fund' => $fund->name, 'date' => Display::date($fund->until_on), 'sum' => Money::show($now)]) }}</p>@endif
    @if ($below)<p class="card mb-3 max-w-3xl !border-amber-300 bg-amber-50 text-sm text-amber-900" role="status">{{ __('funds.below_on', ['date' => Display::date(Carbon::parse($below['day'])), 'sum' => Money::show($below['paisa'])]) }}</p>@endif
    @foreach (['form', 'fund', 'why'] as $box)@error($box)<p class="error mb-3" role="alert">{{ $message }}</p>@enderror @endforeach
    <div class="mb-2 flex flex-wrap gap-2 text-sm">@foreach (['this_month', 'last_month', 'this_year'] as $key)<a href="{{ $at.'?period='.$key }}" @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $period->preset === $key, 'border-gray-200 bg-white text-gray-600' => $period->preset !== $key])>{{ __('reports.presets.'.$key) }}</a>@endforeach</div>
    <form method="GET" action="{{ $at }}" class="mb-4 flex flex-wrap items-end gap-3"><input type="hidden" name="period" value="custom">
        <div><label for="from" class="label">{{ __('funds.from') }}</label><input type="date" id="from" name="from" value="{{ $period->from->toDateString() }}" class="input"></div>
        <div><label for="to" class="label">{{ __('funds.until') }}</label><input type="date" id="to" name="to" value="{{ $period->to->toDateString() }}" class="input"></div>
        <button type="submit" class="btn-secondary">{{ __('funds.look') }}</button>
        @if ($period->error)<p class="error w-full">{{ $period->error }}</p>@endif
    </form>
    <section class="card mb-4 !p-0">
        <p class="flex justify-between gap-3 border-b border-gray-100 px-4 py-3 text-sm font-semibold"><span>{{ __('funds.report.closing') }} ({{ Display::date($period->to) }})</span><span class="tabular-nums">{{ Money::signed($closing) }}</span></p>
        @if ($entries->isEmpty())<p class="px-4 py-3 text-gray-600">{{ __('funds.none_between') }}</p>
        @else<ul class="divide-y divide-gray-100">@foreach ($entries as $e)
            <li class="flex items-start justify-between gap-3 px-4 py-3 text-sm"><span class="min-w-0"><span class="block font-medium">@if ($e['voucher_id'])<a href="{{ route('panel.vouchers.show', $e['voucher_id']) }}" class="hover:underline">{{ $e['label'] }}</a>@else{{ $e['label'] }}@endif @if ($e['back'])<span class="text-gray-600">({{ __('funds.taken_back') }})</span>@endif</span>
                @if ($e['words'])<span class="block text-gray-700">{{ $e['words'] }}</span>@endif
                <span class="block text-xs text-gray-600">{{ Display::date(Carbon::parse($e['day'])) }}@if ($e['number']) · {{ Display::digits($e['number']) }}@endif</span></span>
                <span class="shrink-0 text-right"><span @class(['block font-semibold tabular-nums', 'text-emerald-800' => $e['in'] > 0])>{{ $e['in'] > 0 ? '+ '.Money::show($e['in']) : '− '.Money::show($e['out']) }}</span><span class="block text-xs text-gray-600 tabular-nums">{{ __('funds.left') }} {{ Money::signed($e['left']) }}</span></span></li>
        @endforeach</ul>@endif
        <p class="flex justify-between gap-3 border-t border-gray-100 px-4 py-3 text-sm text-gray-700"><span>{{ __('funds.report.opening') }} ({{ Display::date($period->from) }})</span><span class="tabular-nums">{{ Money::signed($opening) }}</span></p>
    </section>
    {{ $entries->links() }}
    @if ($may && $fund)
        <div class="mt-4 max-w-2xl space-y-3">
            @if ($fund->active)
                @if ($fund->closed)<details class="card" @if ($errors->has('why')) open @endif><summary class="cursor-pointer font-semibold">{{ __('funds.open.title') }}</summary><p class="help">{{ Funds::say('open.help') }}</p>
                    <form method="POST" action="{{ route('panel.funds.closed', $fund) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="closed" value="0"><x-form.text name="why" :label="__('funds.fields.why')" maxlength="250" required /><button type="submit" class="btn-danger">{{ __('funds.open.button') }}</button></form></details>
                @else<form method="POST" action="{{ route('panel.funds.closed', $fund) }}">@csrf<input type="hidden" name="closed" value="1"><button type="submit" class="btn-secondary">{{ __('funds.close.button') }}</button><p class="help">{{ __('funds.close.help') }}</p></form>@endif
            @endif
            <form method="POST" action="{{ route('panel.funds.active', $fund) }}">@csrf<input type="hidden" name="active" value="{{ $fund->active ? 0 : 1 }}"><button type="submit" class="btn-link !px-0">{{ __($fund->active ? 'funds.put_away' : 'funds.take_out') }}</button>@if ($fund->active)<p class="help">{{ __('funds.put_away_help') }}</p>@endif</form>
        </div>
    @endif
</x-layouts.panel>
