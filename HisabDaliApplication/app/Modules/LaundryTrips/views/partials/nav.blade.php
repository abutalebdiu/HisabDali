{{-- M43.04 The pages of fetching and bringing. Needs $at (day, sheet, money, areas). Added by hand (batch 27). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter(['day' => route('panel.laundry_trips.index'), 'sheet' => route('panel.laundry_trips.sheet'), 'money' => Access::allows('service.laundry.bill.view') ? route('panel.laundry_trips.money') : null, 'areas' => route('panel.laundry_areas.index')]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('laundry_trips.title') }}">
    @foreach ($links as $key => $url)
        <a href="{{ $url }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('laundry_trips.nav.'.$key) }}</a>
    @endforeach
</nav>
