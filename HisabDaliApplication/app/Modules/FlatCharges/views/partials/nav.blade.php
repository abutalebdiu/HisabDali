{{-- M50.02 The pages of the service charge. Needs $at, $may. Added by hand (batch 31). --}}
@php $links = array_filter(['index' => 'index', 'sheet' => $may['record'] ? 'sheet' : null, 'dues' => 'dues', 'bills' => 'bills', 'levies' => 'levies', 'receipts' => 'receipts', 'rates' => $may['manage'] ? 'rates' : null, 'report' => 'report', 'settings' => $may['manage'] ? 'settings' : null]); $view = \App\Support\Access\Access::allows('community.building.charge.view'); @endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('flat_charges.title') }}">
    @foreach ($links as $key => $to)@if ($view || $key === 'sheet')<a href="{{ route('panel.flat_charges.'.$to) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('flat_charges.nav.'.$key) }}</a>@endif @endforeach
</nav>
@error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
