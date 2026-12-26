{{-- M63.01 The numbers of what stands in the shop already. Needs $good, $missing. Written by hand (batch 38). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('serials.write')">
    <a href="{{ route('panel.phone_goods.show', $good->item_id) }}" class="btn-link !px-0">← {{ $good->item->name }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('serials.opening_title') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $good->item->name }}</p>
    <section class="card max-w-2xl space-y-3">
        @if ($missing > 0)
            <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('phone_goods.numbers_open', ['n' => Display::number($missing)]) }}</p>
            @include('serials::partials.write', ['action' => route('panel.serials.opening.save', $good->item_id), 'good' => ['kind' => $good->number_kind, 'two' => $good->two_numbers], 'missing' => $missing])
        @else
            <p class="text-gray-700">{{ __('serials.opening_all') }}</p>
        @endif
    </section>
</x-layouts.panel>
