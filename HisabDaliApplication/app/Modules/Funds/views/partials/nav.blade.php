{{-- M48.05 The pages of funds. Needs $at (index, move, report). Added by hand (batch 30). --}}
@php use App\Support\Access\Access; $fundPages = array_filter(['index' => true, 'move' => Access::allows('community.mosque.fund.manage'), 'report' => true]); @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('funds.title') }}">
    @foreach (array_keys($fundPages) as $key)
        <a href="{{ route('panel.funds.'.$key) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('funds.nav.'.$key) }}</a>
    @endforeach
</nav>
