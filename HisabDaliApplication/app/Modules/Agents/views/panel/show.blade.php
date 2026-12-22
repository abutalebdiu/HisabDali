{{-- M19.07 One time money changed hands, and the seller's answer (/panel/agent_money/{id}). Needs $row; $accounts, $categories while it waits. Added by hand (batch 17). --}}
@php
    use App\Modules\Agents\Models\AgentSettlement; use App\Modules\Agents\Support\AgentSettings; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('commerce.seller.remit.confirm');
    $cash = $row->kind === AgentSettlement::CASH;
    [$least, $most] = (array) AgentSettings::get('reason');
@endphp
<x-layouts.panel :title="$row->number">
    <a href="{{ route('panel.agent_money.index') }}" class="btn-link !px-0">← {{ __('agent_money.title') }}</a>
    <h1 class="mt-2 font-mono text-xl font-semibold sm:text-2xl">{{ $row->number }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __('agent_money.kinds.'.$row->kind) }} · {{ $row->agent?->carrierName() }} · {{ __('agent_money.ways.'.$row->way) }}@if ($row->reference) {{ $row->reference }}@endif · {{ Display::date($row->paid_on) }}</p>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @if ($row->isWaiting() && $cash && $may)
                <form method="POST" action="{{ route('panel.agent_money.confirm', $row) }}" class="card grid gap-3 sm:grid-cols-2" novalidate>
                    @csrf
                    <div class="sm:col-span-2"><h2 class="font-semibold">{{ __('agent_money.panel.confirm_title') }}</h2><p class="text-sm text-gray-600">{{ __('agent_money.panel.confirm_help', ['amount' => Money::show($row->said_paisa)]) }}</p></div>
                    @include('agents::panel._books', ['came' => Money::toTaka($row->said_paisa), 'withFees' => $row->fee_paisa > 0])
                    <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('agent_money.panel.confirm_do') }}</button></div>
                </form>
                <details class="card text-sm">
                    <summary class="btn-link !px-0 cursor-pointer">{{ __('agent_money.panel.refuse') }}</summary>
                    <form method="POST" action="{{ route('panel.agent_money.refuse', $row) }}" class="mt-2 max-w-xl space-y-2" novalidate>@csrf<x-form.text name="reason" id="refuse_reason" :label="__('agents.fields.reason')" :minlength="$least" :maxlength="$most" required /><button type="submit" class="btn-secondary">{{ __('agent_money.panel.refuse_do') }}</button></form>
                </details>
            @elseif ($row->isWaiting() && ! $cash && $may)
                <form method="POST" action="{{ route('panel.agent_money.withdraw', $row) }}" class="card text-sm">@csrf<p class="mb-2 text-gray-600">{{ __('agent_money.panel.withdraw_help') }}</p><button type="submit" class="btn-secondary">{{ __('agent_money.panel.withdraw') }}</button></form>
            @endif
            <section class="card overflow-x-auto p-0">
                <table class="table">
                    <thead><tr><th>{{ __('agent_money.order') }}</th>@if ($cash)<th class="text-right">{{ __('agent_money.kinds.cash') }}</th>@endif<th class="text-right">{{ __('agent_money.fee') }}</th></tr></thead>
                    <tbody>
                        @foreach ($row->lines as $line)
                            <tr><td class="whitespace-nowrap font-mono"><a href="{{ route('panel.seller_orders.show', $line->job->seller_order_id) }}" class="btn-link !px-0">{{ $line->job->order?->number }}</a></td>@if ($cash)<td class="whitespace-nowrap text-right">{{ Money::show($line->cash_paisa) }}</td>@endif<td class="whitespace-nowrap text-right">{{ $line->fee_paisa > 0 ? Money::show($line->fee_paisa) : '—' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        </div>
        <aside class="card h-fit space-y-2 text-sm">
            <p @class(['font-semibold', 'text-amber-800' => $row->isWaiting()])>{{ $row->stateLabel() }}</p>
            @if ($cash)<p class="flex justify-between"><span>{{ __('agent_money.sum') }}</span><span>{{ Money::show($row->cash_paisa) }}</span></p>@endif
            @if ($cash && $row->fee_paisa > 0)<p class="flex justify-between"><span>{{ __('agent_money.fee_off') }}</span><span>{{ Money::show($row->fee_paisa) }}</span></p>@endif
            <p class="flex justify-between font-medium"><span>{{ __('agent_money.panel.said') }}</span><span>{{ Money::show($row->said_paisa) }}</span></p>
            @if ($row->came_paisa !== null)<p class="flex justify-between font-medium"><span>{{ __('agent_money.panel.came') }}</span><span>{{ Money::show($row->came_paisa) }}</span></p>@endif
            @if ($row->shortPaisa() > 0)<p class="text-rose-700">{{ __('agent_money.less', ['amount' => Money::show($row->shortPaisa())]) }}</p>@endif
            @if ($row->reason)<p>{{ __('agent_money.why', ['why' => $row->reason]) }}</p>@endif
            @if ($row->remit)<p><a href="{{ route('panel.cod_remits.show', $row->remit) }}" class="btn-link !px-0">{{ __('agent_money.panel.remit', ['number' => $row->remit->number]) }}</a> <span class="block text-xs text-gray-500">{{ __('agent_money.panel.remit_help') }}</span></p>@endif
            @if ($row->voucher)<p>{{ __('agent_money.panel.voucher', ['number' => $row->voucher->number]) }}</p>@endif
        </aside>
    </div>
</x-layouts.panel>
