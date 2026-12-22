{{-- M79.08 A bonus: create. Added by hand (batch 19). --}}
<x-layouts.panel :title="__('payroll.bonus.new')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('payroll.bonus.new') }}</h1>
    <p class="mb-4 text-xs text-gray-500">{{ __('payroll.law') }}</p>
    <form method="POST" action="{{ route('panel.pay_bonuses.store') }}" class="max-w-4xl space-y-4" novalidate>
        @csrf
        @include('payroll::pay_bonuses._form')
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.pay_bonuses.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
