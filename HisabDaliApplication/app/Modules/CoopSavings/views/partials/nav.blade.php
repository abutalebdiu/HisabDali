{{-- M49.02 The pages of savings. Needs $at (index, sheets, dues, backs, rates, report), $may, $waiting. Added by hand (batch 30). --}}
@php $links = array_filter(['index' => 'panel.coop_savings.index', 'dues' => 'panel.coop_savings.dues', 'sheets' => 'panel.coop_savings.sheets', 'backs' => 'panel.coop_savings.backs', 'rates' => $may['manage'] ? 'panel.coop_savings.rates' : null, 'report' => 'panel.coop_savings.report']); @endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('coop_savings.title') }}">
    @foreach ($links as $key => $to)<a href="{{ route($to) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('coop_savings.nav.'.$key) }}@if ($key === 'backs' && $waiting > 0) ({{ \App\Support\Display::number($waiting) }})@endif</a>@endforeach
</nav>
@if ($at === 'rates')
    <nav class="mb-4 flex flex-wrap gap-x-4 gap-y-1 text-sm">@foreach (['rates', 'holiday', 'old', 'settings'] as $sub)<a href="{{ route('panel.coop_savings.'.$sub) }}" @class(['underline', 'font-semibold no-underline' => request()->routeIs('panel.coop_savings.'.$sub)])>{{ __('coop_savings.sub.'.$sub) }}</a>@endforeach</nav>
@endif
@error('form')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
