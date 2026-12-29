{{-- M48.05 The pages of funds. Needs $at (index, reserve, move, report). Added by hand (batch 30). --}}
@php use App\Modules\Funds\Models\Fund; use App\Modules\Funds\Support\Funds; use App\Support\Access\CurrentBusiness; $fundPages = array_filter(['index' => true, 'reserve' => in_array(Fund::RESERVE, Funds::kinds(CurrentBusiness::get()), true), 'move' => Funds::allows('fund.manage'), 'report' => true]); @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ Funds::say('title') }}">
    @foreach (array_keys($fundPages) as $key)
        <a href="{{ route('panel.funds.'.$key) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ Funds::say('nav.'.$key) }}</a>
    @endforeach
</nav>
