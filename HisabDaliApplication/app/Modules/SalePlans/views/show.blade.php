{{-- M63.05 The instalments of one sale: what is open, take money, the days, papers, history. Needs what SalePlanController::show gives. Added by hand (batch 38). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\UsedPhones\Support\UsedBook; use App\Support\Access\Access; use App\Support\Display;
    $manage = \App\Modules\SalePlans\Support\PlanShop::may('manage'); $line = 'flex justify-between gap-3'; $next = $money['next']; $plain = fn (int $p) => $p % 100 === 0 ? (string) intdiv($p, 100) : Money::toTaka($p);
@endphp
<x-layouts.panel :title="__('sale_plans.one', ['number' => $plan->sale->number])">
    <a href="{{ route('panel.sale_plans.index') }}" class="btn-link !px-0">← {{ __('sale_plans.title') }}</a>
    <div class="mb-4 flex max-w-3xl flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ $plan->party->name }}</h1><p class="text-gray-700">{{ $goods }} · {{ $plan->sale->number }} · {{ Display::date($plan->sale->voucher_date) }}</p></div><span class="rounded-full bg-gray-100 px-3 py-1 text-sm">{{ __('sale_plans.states.'.$plan->state) }}</span></div>
    <div class="max-w-3xl space-y-4">
        @error('form')<p class="error">{{ $message }}</p>@enderror
        @if ($plan->state === 'ended')<p class="card">{{ __('sale_plans.show.ended') }}</p>@endif
        <section class="card space-y-1 text-sm">
            <p class="{{ $line }}"><span>{{ __('sale_plans.figures.sale') }}</span><span>{{ Money::show((int) $plan->sale->total_paisa) }}</span></p>
            <p class="{{ $line }}"><span>{{ __('sale_plans.figures.down') }}</span><span>{{ Money::show((int) $plan->sale->paid_paisa + $plan->before_paisa) }}</span></p>
            <p class="{{ $line }}"><span>{{ __('sale_plans.figures.total') }}</span><span>{{ Money::show($money['total']) }}</span></p>
            <p class="{{ $line }}"><span>{{ __('sale_plans.figures.paid') }}</span><span>{{ Money::show($money['paid']) }}</span></p>
            <p class="{{ $line }} text-base font-semibold"><span>{{ __('sale_plans.figures.open') }}</span><span>{{ Money::show($money['open']) }}</span></p>
            @if ($money['late'] > 0)<p class="{{ $line }} font-medium text-rose-700"><span>{{ __('sale_plans.figures.late') }}</span><span>{{ Money::show($money['late']) }}</span></p>@endif
            @if ($plan->guarantor)<p class="{{ $line }}"><span>{{ __('sale_plans.show.guarantor') }}</span><span>{{ $plan->guarantor->name }}</span></p>@endif
            @if (filled($plan->note))<p class="whitespace-pre-line pt-1">{{ $plan->note }}</p>@endif
        </section>
        <div class="flex flex-wrap gap-2"><a href="{{ route('panel.sale_plans.card', $plan) }}" class="btn-secondary">{{ __('sale_plans.show.card') }}</a>
            @if ($manage && $plan->state === 'active')<a href="{{ route('panel.sale_plans.edit', $plan) }}" class="btn-secondary">{{ __('sale_plans.show.edit') }}</a>@endif
            @if ($money['open'] > 0 && Access::allows('core.party.reminder.create'))<a href="{{ route('panel.parties.reminder_create', ['party' => [$plan->party_id]]) }}" class="btn-secondary">{{ __('sale_plans.show.remind') }}</a>@endif
            @if (Access::allows('core.sales.sale.view'))<a href="{{ route('panel.sales.show', $plan->voucher_id) }}" class="btn-secondary">{{ __('sale_plans.show.sale') }}</a>@endif</div>

        @if ($manage && $money['open'] > 0)
            <form id="pay" method="POST" action="{{ route('panel.sale_plans.pay', $plan) }}" class="card" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><h2 class="font-semibold">{{ __('sale_plans.show.pay') }}</h2>
                <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="amount" :label="__('sale_plans.fields.amount')" :value="$plain(max($money['late'], $next['left']))" /><x-form.select name="account_id" :label="__('sale_plans.fields.account_id')" :options="$accounts" :value="$cash" /></div>
                <p class="help">{{ __('sale_plans.show.pay_help') }} {{ __('sale_plans.show.pay_all', ['sum' => Money::show($money['open'])]) }}</p><button type="submit" class="btn-primary mt-3">{{ __('sale_plans.show.pay_save') }}</button></form>
        @endif

        <section class="card !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('sale_plans.show.rows') }}</h2><ul class="divide-y divide-gray-100">@foreach ($money['rows'] as $r)
            <li class="{{ $line }} px-4 py-2 text-sm"><span>{{ Display::number($r['no']) }}. {{ UsedBook::day($r['due_on']) }} @if ($plan->state !== 'ended')<span @class(['ml-1', 'font-medium text-rose-700' => $r['state'] === 'late', 'text-emerald-800' => $r['state'] === 'paid', 'text-gray-600' => ! in_array($r['state'], ['late', 'paid'], true)])>{{ __('sale_plans.row_states.'.$r['state'], ['n' => Display::number(max(0, $r['days']))]) }}</span>@endif</span>
                <span class="text-right">{{ Money::show($r['amount']) }}@if ($r['paid'] > 0 && $r['left'] > 0)<span class="block text-gray-600">{{ __('sale_plans.left', ['sum' => Money::show($r['left'])]) }}</span>@endif</span></li>@endforeach</ul></section>

        @if ($papers->isNotEmpty())<section class="card text-sm"><h2 class="font-semibold">{{ __('sale_plans.show.papers') }}</h2><ul class="mt-1 divide-y divide-gray-100">@foreach ($papers as $p)
            <li class="{{ $line }} py-2"><span>{{ Display::date($p['voucher']->voucher_date) }} · {{ $p['voucher']->number }}@if ($p['voucher']->status !== 'posted') ({{ __('sale_plans.show.gone') }})@elseif ($p['voucher']->voucher_type === 'collection') · <a class="btn-link !px-0" href="{{ route('panel.sale_plans.receipt', [$plan, $p['voucher']]) }}">{{ __('sale_plans.show.receipt') }}</a>@endif</span><span>{{ Money::show($p['paisa']) }}</span></li>@endforeach</ul></section>@endif

        <section class="card text-sm"><h2 class="font-semibold">{{ __('sale_plans.show.text') }}</h2><p class="mt-2 select-all whitespace-pre-line rounded-lg bg-gray-50 px-3 py-2">{{ $text }}</p></section>
        @if ($manage && $plan->state !== 'ended')<details class="card text-sm" @if ($errors->hasAny(['guarantor.*', 'remind_days', 'note'])) open @endif><summary class="cursor-pointer">{{ __('sale_plans.show.more') }} · {{ __('sale_plans.show.remind_days', ['n' => Display::number($plan->remind_days)]) }}</summary>
            <form method="POST" action="{{ route('panel.sale_plans.details', $plan) }}" class="mt-2 space-y-3" novalidate>@csrf @method('PUT')@include('sale_plans::partials.more')<button type="submit" class="btn-secondary">{{ __('sale_plans.show.more_save') }}</button></form></details>@endif
        @if ($plan->changes->isNotEmpty())<details class="card text-sm"><summary class="cursor-pointer">{{ __('sale_plans.show.history') }}</summary><ul class="mt-2 space-y-2">@foreach ($plan->changes as $c)
            <li><p>{{ Display::date($c->created_at->timezone('Asia/Dhaka')) }} · {{ __('sale_plans.show.kinds.'.$c->kind) }}@if ($c->word): {{ $c->word }}@endif @if ($c->user) ({{ $c->user->name }})@endif</p>@if ($c->kind !== 'ended')<p class="text-gray-600">{{ __('sale_plans.show.before') }}: {{ collect($c->rows_before)->map(fn ($r) => UsedBook::day($r[0]).' '.Money::show((int) $r[1]))->implode(', ') }}</p>@endif</li>@endforeach</ul></details>@endif
    </div>
</x-layouts.panel>
