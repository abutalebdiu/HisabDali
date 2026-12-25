{{-- M56.01 Which bill: big buttons. Added by hand (batch 34). --}}
<x-layouts.panel :title="__('my_bills.new')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.my_bills.index') }}" class="btn-link !px-0">← {{ __('my_bills.title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('my_bills.which') }}</h1>
    @include('my_bills::partials.kinds')
</x-layouts.panel>
