{{-- M42.01 Add somebody to the staff of the salon. Added by hand (batch 26). --}}
<x-layouts.panel :title="__('salon_services.staff.new')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.salon_services.staff.index') }}" class="btn-link !px-0">← {{ __('salon_services.staff.title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('salon_services.staff.new') }}</h1>
    <form method="POST" action="{{ route('panel.salon_services.staff.store') }}" class="max-w-3xl" novalidate>
        @csrf
        @include('salon_services::staff._form')
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
