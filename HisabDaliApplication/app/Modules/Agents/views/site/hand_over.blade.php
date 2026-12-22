{{-- M19.07 "I gave the seller this money" (/agent/money/{seller}). Needs $seller, $rows, $setOff, $fees. Added by hand (batch 17). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.site :title="__('agent_money.agent.hand_title', ['seller' => $seller->name])">
    <section class="mx-auto max-w-2xl px-4 py-6">
        <a href="{{ route('agent.money') }}" class="text-sm text-emerald-700 hover:underline">← {{ __('agent_money.agent.title') }}</a>
        <h1 class="mt-2 text-2xl font-bold text-gray-900">{{ __('agent_money.agent.hand_title', ['seller' => $seller->name]) }}</h1>
        <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('agent_money.agent.hand_help') }}</p>
        <form method="POST" action="{{ route('agent.money.store', $seller->id) }}" class="space-y-4 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm" novalidate>
            @csrf
            <p class="text-sm">{{ __('agent_money.sum') }}: <span class="font-semibold">{{ Money::show((int) $rows->sum('left')) }}</span></p>
            @include('agents::partials.lines', ['rows' => $rows, 'fees' => $fees, 'feeLabel' => __('agent_money.agent.pick_fees')])
            <p class="help">{{ __($setOff ? 'agent_money.agent.pick_fees_help' : 'agent_money.agent.no_set_off') }}</p>
            @include('agents::partials.how')
            <button type="submit" class="btn-primary h-12 w-full justify-center text-base">{{ __('agent_money.agent.send') }}</button>
        </form>
    </section>
</x-layouts.site>
