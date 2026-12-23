{{-- M43.03 The pages of the work. Needs $at (board, scan, uncollected, report, settings). Added by hand (batch 27). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter(['board' => route('panel.laundry_work.index'), 'scan' => Access::allows('service.laundry.work.manage') ? route('panel.laundry_work.scan') : null, 'uncollected' => route('panel.laundry_work.uncollected'),
        'print' => route('panel.laundry_work.print'), 'report' => route('panel.laundry_work.report'), 'settings' => Access::allows('service.laundry.price.manage') ? route('panel.laundry_work.settings') : null]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('laundry_work.title') }}">
    @foreach ($links as $key => $url)
        <a href="{{ $url }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('laundry_work.nav.'.$key) }}</a>
    @endforeach
</nav>
