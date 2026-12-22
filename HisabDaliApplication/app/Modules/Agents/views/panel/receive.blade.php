{{-- M19.07 The seller writes money an agent brought (/panel/agent_money/receive/{agent}). Needs $agent, $rows, $fees, $accounts, $categories. Added by hand (batch 17). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('agent_money.panel.receive_title', ['agent' => $agent->carrierName()])">
    <a href="{{ route('panel.agent_money.index') }}" class="btn-link !px-0">← {{ __('agent_money.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold sm:text-2xl">{{ __('agent_money.panel.receive_title', ['agent' => $agent->carrierName()]) }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('agent_money.panel.receive_help') }}</p>
    <form method="POST" action="{{ route('panel.agent_money.receive.store', $agent) }}" class="max-w-3xl space-y-4" novalidate>
        @csrf
        <section class="card space-y-3">@include('agents::partials.lines', ['rows' => $rows, 'fees' => $fees, 'feeLabel' => __('agent_money.panel.keep_fees'), 'tickFees' => false])</section>
        <section class="card grid gap-3 sm:grid-cols-2">
            @include('agents::partials.how')
            @include('agents::panel._books', ['came' => Money::toTaka((int) $rows->sum('left')), 'withFees' => $fees->isNotEmpty()])
        </section>
        <button type="submit" class="btn-primary">{{ __('agent_money.panel.confirm_do') }}</button>
    </form>
</x-layouts.panel>
