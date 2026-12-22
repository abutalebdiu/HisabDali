{{-- M19.07 Sellers' money in the agent's hand and what was given or got (/agent/money). Needs $agent, $cash, $fees, $sellers, $settlements. Added by hand (batch 17). --}}
@php
    use App\Modules\Agents\Models\AgentSettlement; use App\Modules\Agents\Support\AgentSettings; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $day = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y'));
    $box = 'rounded-2xl border border-gray-200 bg-white p-4 shadow-sm';
    [$least, $most] = (array) AgentSettings::get('reason');
@endphp
<x-layouts.site :title="__('agent_money.agent.title')">
    <section class="mx-auto max-w-2xl px-4 py-6">
        <h1 class="mb-3 text-2xl font-bold text-gray-900">{{ __('agent_money.agent.title') }}</h1>
        @include('agents::site._nav', ['here' => 'money'])
        <p class="mb-4 text-sm text-gray-600">{{ __('agent_money.agent.intro') }}</p>
        @error('reason')<p class="mb-4 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert">{{ $message }}</p>@enderror
        <dl class="mb-5 grid grid-cols-2 gap-3">
            <div class="{{ $box }}"><dt class="text-sm text-gray-600">{{ __('agent_money.agent.cash') }}</dt><dd @class(['text-xl font-semibold', 'text-rose-700' => $cash > $agent->cash_limit_paisa])>{{ Money::show($cash) }}</dd><dd class="text-xs text-gray-500">{{ __('agent_money.agent.limit', ['limit' => Money::show($agent->cash_limit_paisa)]) }}</dd></div>
            <div class="{{ $box }}"><dt class="text-sm text-gray-600">{{ __('agent_money.agent.fees') }}</dt><dd class="text-xl font-semibold">{{ Money::show($fees) }}</dd></div>
        </dl>

        <h2 class="mb-2 text-lg font-bold">{{ __('agent_money.agent.by_seller') }}</h2>
        @forelse ($sellers as $s)
            @php $open = $s->rows->where('waiting', false); $told = $s->rows->where('waiting', true); @endphp
            <article class="{{ $box }} mb-3 text-sm">
                <p class="flex flex-wrap items-center justify-between gap-2 text-base font-semibold"><span>{{ $s->name }}</span><span>{{ Money::show((int) $s->rows->sum('left')) }}</span></p>
                @if ($open->isNotEmpty())<p class="text-gray-600">{{ __('agent_money.orders', ['count' => Display::number($open->count())]) }} · {{ __('agent_money.panel.oldest', ['day' => $day($open->min('since'))]) }}@if ($open->contains('late', true)) <span class="text-rose-700">({{ __('agent_money.late') }})</span>@endif</p>@endif
                @if ($told->isNotEmpty())<p class="text-gray-600">{{ __('agent_money.agent.waiting', ['amount' => Money::show((int) $told->sum('left'))]) }}</p>@endif
                @if ($s->fees > 0)<p class="text-gray-600">{{ __('agent_money.agent.fees') }}: {{ Money::show($s->fees) }}</p>@endif
                @if ($open->isNotEmpty())<a href="{{ route('agent.money.create', $s->id) }}" class="btn-primary mt-3 h-11 w-full justify-center">{{ __('agent_money.agent.give') }}</a>@endif
            </article>
        @empty
            <p class="{{ $box }} mb-3 text-sm text-gray-600">{{ __('agent_money.agent.none') }}</p>
        @endforelse

        <h2 class="mt-5 mb-2 text-lg font-bold">{{ __('agent_money.agent.list') }}</h2>
        @forelse ($settlements as $row)
            <article class="{{ $box }} mb-3 space-y-1 text-sm">
                <p class="flex flex-wrap items-center justify-between gap-2"><span class="font-medium">{{ __('agent_money.kinds.'.$row->kind) }} · {{ $row->business?->name }}</span><span class="text-base font-semibold">{{ Money::show($row->said_paisa) }}</span></p>
                <p class="text-gray-600"><span class="font-mono text-xs">{{ $row->number }}</span> · {{ __('agent_money.ways.'.$row->way) }}@if ($row->reference) {{ $row->reference }}@endif · {{ Display::date($row->paid_on) }}</p>
                @if ($row->kind === AgentSettlement::CASH && $row->fee_paisa > 0)<p class="text-gray-600">{{ __('agent_money.fee_off') }}: {{ Money::show($row->fee_paisa) }}</p>@endif
                <p>{{ $row->stateLabel() }}@if ($row->shortPaisa() > 0) · <span class="text-rose-700">{{ __('agent_money.less', ['amount' => Money::show($row->shortPaisa())]) }}</span>@endif</p>
                @if ($row->reason)<p class="text-gray-600">{{ __('agent_money.why', ['why' => $row->reason]) }}</p>@endif
                @if ($row->isWaiting() && $row->kind === AgentSettlement::CASH)
                    <form method="POST" action="{{ route('agent.money.withdraw', $row) }}">@csrf<button type="submit" class="btn-link !px-0">{{ __('agent_money.agent.withdraw') }}</button></form>
                @elseif ($row->isWaiting())
                    <form method="POST" action="{{ route('agent.money.answer', $row) }}" class="pt-1">@csrf<input type="hidden" name="got" value="yes"><button type="submit" class="btn-primary h-11 w-full justify-center">{{ __('agent_money.agent.got') }}</button></form>
                    <details>
                        <summary class="cursor-pointer text-gray-700">{{ __('agent_money.agent.not_got') }}</summary>
                        <form method="POST" action="{{ route('agent.money.answer', $row) }}" class="mt-2 space-y-2" novalidate>@csrf<input type="hidden" name="got" value="no"><x-form.text name="reason" :id="'reason_'.$row->id" :label="__('agents.fields.reason')" :minlength="$least" :maxlength="$most" required /><button type="submit" class="btn-secondary">{{ __('agent_money.agent.not_got_do') }}</button></form>
                    </details>
                @endif
            </article>
        @empty
            <p class="{{ $box }} text-sm text-gray-600">{{ __('agent_money.agent.no_list') }}</p>
        @endforelse
        <div class="mt-3">{{ $settlements->links() }}</div>
    </section>
</x-layouts.site>
