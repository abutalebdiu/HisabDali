{{-- M50.06 One whole mobile, once. Needs $visit, $number, $back. Added by hand (batch 51). --}}
@php use App\Support\Display; $local = '0'.substr($number, 4); @endphp
<x-layouts.panel :title="__('gate_book.number.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('gate_book.number.title') }}</h1>
    <div class="card max-w-md space-y-3">
        <p>{{ $visit->name }} · {{ $visit->place() }}</p>
        <p class="text-2xl font-semibold tracking-wide">{{ Display::digits($local) }}</p>
        <p class="text-sm text-gray-600">{{ __('gate_book.number.help') }}</p>
        <p class="flex flex-wrap gap-2"><a href="tel:{{ $number }}" class="btn-primary">{{ __('gate_book.number.call') }}</a><a href="{{ $back }}" class="btn-secondary">{{ __('gate_book.number.back') }}</a></p>
    </div>
</x-layouts.panel>
