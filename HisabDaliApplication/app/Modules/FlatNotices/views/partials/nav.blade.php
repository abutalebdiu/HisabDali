{{-- M50.05 The pages of notices. Needs $at (index, dues, accounts). Added by hand (batch 31). --}}
@php use App\Support\Access\Access; $noticePages = array_filter(['index' => 'panel.flat_notices.index', 'accounts' => 'panel.flat_notices.accounts.index', 'dues' => Access::allows('community.building.notice.send') && Access::allows('community.building.charge.view') ? 'panel.flat_notices.dues' : null]); @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('flat_notices.title') }}">
    @foreach ($noticePages as $key => $name)
        <a href="{{ route($name) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('flat_notices.nav.'.$key) }}</a>
    @endforeach
</nav>
