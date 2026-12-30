{{-- M50.06 The gate book is off: what it is, and the button for who may. Needs $business, $left (older lines), $may. Added by hand (batch 51). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('gate_book.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('gate_book.title') }}</h1>
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    <section class="card mb-5 max-w-2xl">
        <p>{{ __('gate_book.off.what') }}</p>
        <ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-gray-700">@foreach ((array) __('gate_book.off.points') as $point)<li>{{ $point }}</li>@endforeach</ul>
        <div class="mt-4 border-t border-gray-100 pt-4">@if ($may['setting'])@include('gate_book::partials.settings_form', ['button' => __('gate_book.off.open')])@else<p class="text-gray-700">{{ __('gate_book.off.others') }}</p>@endif</div>
    </section>
    @if ($may['setting'])@include('gate_book::partials.notice')@endif
    @if ($left > 0)<section class="card max-w-2xl"><h2 class="font-semibold">{{ __('gate_book.off.left_title') }}</h2><p class="mt-1 text-sm text-gray-700">{{ __('gate_book.off.left', ['n' => Display::number($left)]) }}</p>
        <form method="POST" action="{{ route('panel.gate_book.close') }}" class="mt-3 space-y-3">@csrf<label class="flex items-start gap-2 text-sm"><input type="checkbox" name="wipe" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300" required> {{ __('gate_book.settings.wipe') }}</label><button type="submit" class="btn-danger">{{ __('gate_book.settings.wipe_only') }}</button></form></section>@endif
</x-layouts.panel>
