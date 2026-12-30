{{-- M50.06 The pages of the gate book. Needs $at (index, days, settings), $may. Added by hand (batch 51). --}}
@php $links = array_filter(['index' => $may['create'] || $may['view'] ? 'panel.gate_book.index' : null, 'days' => $may['view'] ? 'panel.gate_book.days' : null, 'settings' => $may['setting'] ? 'panel.gate_book.settings' : null]); @endphp
@if (count($links) > 1)<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('gate_book.title') }}">
    @foreach ($links as $key => $to)<a href="{{ route($to) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('gate_book.nav.'.$key) }}</a>@endforeach
</nav>@endif
@error('form')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
