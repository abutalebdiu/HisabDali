{{-- M74.05 Which cost: the big buttons (/panel/coaching_costs/create without a kind). Added by hand (batch 44). --}}
<x-layouts.panel :title="__('coaching_costs.write')">
    @allowed('education.coaching.cost.view')<p class="mb-2 text-sm"><a href="{{ route('panel.coaching_costs.index') }}" class="btn-link !px-0">← {{ __('coaching_costs.title') }}</a></p>@endallowed
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('coaching_costs.write') }}</h1>
    @include('coaching_costs::partials.buttons')
</x-layouts.panel>
