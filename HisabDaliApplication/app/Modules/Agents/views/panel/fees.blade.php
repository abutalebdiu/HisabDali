{{-- M19.07 The seller writes the fees paid to an agent (/panel/agent_money/fees/{agent}). Needs $agent, $fees, $accounts, $categories. Added by hand (batch 17). --}}
<x-layouts.panel :title="__('agent_money.panel.fees_title', ['agent' => $agent->carrierName()])">
    <a href="{{ route('panel.agent_money.index') }}" class="btn-link !px-0">← {{ __('agent_money.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold sm:text-2xl">{{ __('agent_money.panel.fees_title', ['agent' => $agent->carrierName()]) }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('agent_money.panel.fees_help') }}</p>
    <form method="POST" action="{{ route('panel.agent_money.fees.store', $agent) }}" class="max-w-3xl space-y-4" novalidate>
        @csrf
        <section class="card">@include('agents::partials.lines', ['rows' => collect(), 'fees' => $fees, 'feeLabel' => __('agent_money.panel.pick_fees')])</section>
        <section class="card grid gap-3 sm:grid-cols-2">
            @include('agents::partials.how')
            <x-form.select name="account_id" :label="__('agent_money.fields.account_id')" :value="array_key_first($accounts)" :options="$accounts" required />
            <x-form.select name="fee_category_id" :label="__('agent_money.fields.fee_category_id')" :options="$categories" required />
        </section>
        <button type="submit" class="btn-primary">{{ __('agent_money.panel.fees_do') }}</button>
    </form>
</x-layouts.panel>
