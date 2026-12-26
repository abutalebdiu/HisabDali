{{-- M63.05 New days or sums for what is left, with a word (/panel/sale_plans/{id}/edit). Needs $plan, $money, $rows. Added by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('sale_plans.edit.title')">
    <a href="{{ route('panel.sale_plans.show', $plan) }}" class="btn-link !px-0">← {{ __('sale_plans.one', ['number' => $plan->sale->number]) }}</a>
    <h1 class="mb-2 text-xl font-semibold sm:text-2xl">{{ __('sale_plans.edit.title') }} · {{ $plan->party->name }}</h1><p class="mb-4 text-gray-700">{{ __('sale_plans.edit.help', ['sum' => Money::show($money['open'])]) }}</p>
    <form method="POST" action="{{ route('panel.sale_plans.update', $plan) }}" class="card max-w-3xl space-y-3" novalidate>@csrf @method('PUT')
        @include('sale_plans::partials.rows')
        <x-form.text name="word" :label="__('sale_plans.fields.word')" maxlength="200" required /><button type="submit" class="btn-primary">{{ __('sale_plans.edit.save') }}</button></form>
</x-layouts.panel>
