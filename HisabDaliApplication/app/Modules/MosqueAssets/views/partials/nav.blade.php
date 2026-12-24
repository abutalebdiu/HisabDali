{{-- M48.07 The pages of the assets. Needs $at (places, things, look, report). Added by hand (batch 30). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter(['places' => route('panel.mosque_assets.index'), 'things' => route('panel.mosque_assets.index', ['group' => 'things']), 'look' => Access::allows('community.mosque.asset.manage') ? route('panel.mosque_assets.look') : null, 'report' => route('panel.mosque_assets.report')]);
@endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('mosque_assets.title') }}">
    @foreach ($links as $key => $to)<a href="{{ $to }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('mosque_assets.nav.'.$key) }}</a>@endforeach
</nav>
@error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
