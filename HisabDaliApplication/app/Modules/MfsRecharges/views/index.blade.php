{{-- M65.04 Recharge at the counter (/panel/mfs_recharges?company=…&total=1). Needs what MfsRechargeController::index gives. No field for a customer. Added by hand (batch 39). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $total = $total || old('total'); $picked = is_string(old('float_id')) ? old('float_id') : $company; $pressed = is_string(old('chip')) ? old('chip') : null; $sold = collect($report['rows'])->keyBy('key'); @endphp
<x-layouts.panel :title="__('mfs_recharges.title')">
    @include('mfs_floats::partials.nav', ['at' => 'recharges'])
    @include('mfs_recharges::partials.nav', ['at' => 'index'])
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('mfs_recharges.title') }}</h1>
    @include('mfs_floats::partials.low', ['rows' => $balances->where('kind', 'recharge')->values()])
    @if ($closed)
        <section class="card mb-4 max-w-3xl"><p>{{ __('mfs_entries.today_closed') }}</p>@allowed('commerce.mfs_agent.day.close')<a class="btn-secondary mt-3" href="{{ route('panel.mfs_days.show', $today) }}">{{ __('mfs_entries.to_day') }}</a>@endallowed</section>
    @elseif ($floats->isEmpty())
        <p class="card max-w-3xl text-gray-600">{{ __('mfs_recharges.none') }} @allowed('commerce.mfs_agent.float.manage')<a href="{{ route('panel.mfs_floats.create') }}" class="underline">{{ __('mfs_recharges.add_float') }}</a>@endallowed</p>
    @else
        <form method="POST" action="{{ route('panel.mfs_recharges.store') }}" class="card mb-4 max-w-3xl space-y-4" novalidate>@csrf <input type="hidden" name="form_key" value="{{ $formKey }}">
            <p class="flex gap-2 text-sm"><a href="{{ route('panel.mfs_recharges.index', array_filter(['company' => $company])) }}" @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ! $total, 'border-gray-200' => $total])>{{ __('mfs_recharges.one') }}</a><a href="{{ route('panel.mfs_recharges.index', array_filter(['company' => $company]) + ['total' => 1]) }}" @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $total, 'border-gray-200' => ! $total])>{{ __('mfs_recharges.whole') }}</a></p>
            <fieldset><legend class="label">{{ __('mfs_recharges.fields.float_id') }}</legend>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">@foreach ($floats as $id => $f)<label class="flex cursor-pointer items-center gap-2 rounded-lg border border-gray-200 px-3 py-3 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="radio" name="float_id" value="{{ $id }}" class="h-5 w-5 border-gray-300 text-emerald-600" @checked($picked === $id)><span class="min-w-0"><span class="block font-medium">{{ $f->name }}</span>
                    @if ($b = $balances->get($id))<span @class(['block text-sm tabular-nums', 'text-red-700' => $b['is_low'] || $b['balance'] < 0, 'text-gray-600' => ! $b['is_low'] && $b['balance'] >= 0])>{{ Money::signed($b['balance']) }}</span>@endif</span></label>@endforeach</div>
                @error('float_id')<p class="error" role="alert">{{ $message }}</p>@enderror</fieldset>
            <div>
                @unless ($total)<div class="mb-2 flex flex-wrap gap-2">@foreach ($chips as $c)<label class="cursor-pointer rounded-full border border-gray-200 px-4 py-2 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="radio" name="chip" value="{{ $c }}" class="sr-only" @checked($pressed === (string) $c)>{{ Money::show($c * 100) }}</label>@endforeach</div>@endunless
                <x-form.number name="amount" :label="$total ? __('mfs_recharges.fields.total_amount') : __('mfs_recharges.fields.amount')" :decimals="0" class="py-3 text-2xl" />
            </div>
            @if ($total)<input type="hidden" name="total" value="1"><div class="grid gap-3 sm:grid-cols-2"><x-form.number name="n" :label="__('mfs_recharges.fields.n')" :decimals="0" required /><x-form.date name="day" :label="__('mfs_recharges.fields.day')" :value="$today" required /></div>@endif
            <details @if ($errors->has('taken') || filled(old('taken'))) open @endif><summary class="cursor-pointer text-sm font-medium">{{ __('mfs_recharges.pack.title') }}</summary><p class="help">{{ __('mfs_recharges.pack.help') }}</p><div class="mt-2 max-w-xs"><x-form.number name="taken" :label="__('mfs_recharges.fields.taken')" :decimals="0" /></div></details>
            @include('mfs_floats::partials.sure')
            <button type="submit" class="btn-primary w-full py-3 text-lg sm:w-auto">{{ __('ui.save') }}</button>
        </form>
    @endif
    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('mfs_recharges.today.title') }}</h2>
        @if ($sold->isEmpty() && $recent->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('mfs_recharges.today.nothing') }}</p>@endif
        <ul class="divide-y divide-gray-100 text-sm">@foreach ($sold as $row)@if ($row['n'] > 0)<li class="flex justify-between gap-3 py-2"><span class="font-medium">{{ $row['name'] }}</span><span class="tabular-nums">{{ __('mfs_recharges.today.sold', ['n' => Display::number($row['n']), 'sum' => Money::show($row['amount'])]) }}</span></li>@endif @endforeach</ul>
        @if ($earns && $report['sums'])<p class="mt-2 font-semibold">{{ __('mfs_recharges.today.earned', ['sum' => Money::show($report['sums']['earned'])]) }}</p><p class="help">{{ __('mfs_recharges.today.earned_help') }}</p>@endif
        @if ($recent->isNotEmpty())<h3 class="mt-3 text-sm font-semibold">{{ __('mfs_recharges.today.last') }}</h3>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($recent as $e)
                <li class="flex items-start justify-between gap-3 py-2"><span class="min-w-0"><span class="block">{{ Display::digits($e->entered_at->timezone('Asia/Dhaka')->format('H:i')) }} · {{ $e->float->name }}@if ($e->n > 1) · {{ __('mfs_recharges.today.many', ['n' => Display::number($e->n)]) }}@endif @if ($e->taken_paisa && ($earns || (string) $e->created_by === (string) auth()->id())) · {{ __('mfs_recharges.today.taken', ['sum' => Money::show($e->taken_paisa)]) }}@endif</span>
                    @if (in_array($e->getKey(), $undo, true))@include('mfs_commissions::partials.undo', ['action' => route('panel.mfs_recharges.undo', $e->getKey())])@endif</span>
                    <span class="shrink-0 text-right"><span @class(['tabular-nums', 'font-semibold' => $e->stands(), 'text-gray-400 line-through' => ! $e->stands()])>{{ Money::show($e->amount_paisa) }}</span>@unless ($e->stands())<span class="block text-red-700">{{ __('mfs_commissions.undo.undone') }}</span>@endunless</span></li>
            @endforeach</ul>@endif
    </section>
    <div class="max-w-3xl space-y-1 text-sm text-gray-600"><p>{{ __('mfs_recharges.agent_too') }} @allowed('commerce.mfs_agent.commission.manage')<a href="{{ route('panel.mfs_commission_rates.index') }}" class="underline">{{ __('mfs_commissions.nav.rates') }}</a>@endallowed</p><p>{{ __('mfs_recharges.no_credit') }}</p></div>
</x-layouts.panel>
