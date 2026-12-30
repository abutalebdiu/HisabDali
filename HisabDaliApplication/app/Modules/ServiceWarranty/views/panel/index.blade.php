{{-- M81.13 Buyers who asked the open business to come again under the warranty (/panel/service_warranty): first those who wait for a day, then all. Needs $claims (with booking, visit). Added by hand (batch 51). --}}
@php use App\Modules\ServiceBookings\Support\BookingWords as W; @endphp
<x-layouts.panel :title="__('service_warranty.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('service_warranty.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('service_warranty.panel.list_intro') }}</p>
    @include('service_warranty::partials.waiting')
    <h2 class="mt-6 mb-2 font-semibold">{{ __('service_warranty.panel.history') }}</h2>
    @if ($claims->isEmpty())
        <p class="card text-sm text-gray-600">{{ __('service_warranty.panel.list_empty') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($claims as $claim)
                <li class="card flex flex-wrap items-center gap-3 text-sm">
                    <span class="min-w-0 flex-1"><span class="block font-medium">{{ W::what($claim->booking) }}</span><span class="block text-gray-600"><span class="font-mono">{{ $claim->booking->number }}</span> · {{ W::time($claim->asked_at) }}</span></span>
                    @include('service_warranty::partials.state')
                    <a href="{{ route('panel.service_bookings.show', $claim->booking->number) }}#warranty" class="btn-secondary">{{ __('service_warranty.panel.open') }}</a>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $claims->links() }}</div>
    @endif
</x-layouts.panel>
