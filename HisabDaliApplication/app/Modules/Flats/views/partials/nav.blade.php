{{-- M50.01 The pages of flats. Needs $at (index, people, many, away). Added by hand (batch 31). --}}
@php $links = array_filter(['index' => 'panel.flats.index', 'people' => 'panel.flats.people', 'many' => \App\Support\Access\Access::allows('community.building.flat.manage') ? 'panel.flats.many' : null, 'away' => 'panel.flats.away']); @endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('flats.title') }}">
    @foreach ($links as $key => $to)<a href="{{ route($to) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('flats.nav.'.$key) }}</a>@endforeach
</nav>
@error('form')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
