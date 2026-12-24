{{-- M52 A month with arrows. Needs $month ("2026-12"), $to (callable: month => address). Added by hand (batch 32). --}}
@php use App\Modules\Budgets\Support\Months; @endphp
<nav class="mb-3 flex items-center justify-between gap-2 rounded-xl border border-gray-200 bg-white px-2 py-1.5" aria-label="{{ __('budgets.month') }}">
    <a href="{{ $to(Months::add($month, -1)) }}" class="btn-link" rel="prev">← {{ Months::label(Months::add($month, -1)) }}</a>
    <strong class="text-center">{{ Months::label($month) }}</strong>
    @if ($month < Months::now())<a href="{{ $to(Months::add($month, 1)) }}" class="btn-link" rel="next">{{ Months::label(Months::add($month, 1)) }} →</a>@else<span></span>@endif
</nav>
