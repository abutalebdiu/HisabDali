{{-- M79.08 A bonus: edit. Added by hand (batch 19). --}}
<x-layouts.panel :title="__('payroll.bonus.edit')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('payroll.bonus.edit') }}</h1>
    <p class="mb-4 text-xs text-gray-500">{{ __('payroll.law') }}</p>
    <form method="POST" action="{{ route('panel.pay_bonuses.update', $bonus) }}" class="max-w-4xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        @include('payroll::pay_bonuses._form')
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.pay_bonuses.show', $bonus) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
