{{-- M55.02 With whom? The tenants without an agreement. Needs $tenancies, $may. Added by hand (batch 34). --}}
<x-layouts.panel :title="__('rent_agreements.pick.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.rent_agreements.index') }}" class="btn-link !px-0">← {{ __('rent_agreements.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('rent_agreements.pick.title') }}</h1>
    @if ($tenancies->isEmpty())<div class="card max-w-2xl"><p>{{ __('rent_agreements.pick.none') }}</p>@if ($may['tenant_manage'])<a href="{{ route('panel.rent_tenants.create') }}" class="btn-primary mt-3">+ {{ __('rent_tenants.add') }}</a>@endif</div>
    @else @include('rent_terms::partials.without', ['tenancies' => $tenancies])@endif
</x-layouts.panel>
