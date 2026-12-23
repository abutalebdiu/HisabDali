{{-- M40.04 One month back or on. Needs $month, $go (fn(string month): string). Added by hand (batch 26). --}}
@php use App\Modules\Budgets\Support\Months; $before = Months::add($month, -1); $next = Months::add($month, 1); @endphp
<nav class="mb-3 flex items-center justify-between gap-2 rounded-xl border border-gray-200 bg-white px-2 py-1.5 print:hidden" aria-label="{{ __('charging.month') }}">
    <a href="{{ $go($before) }}" class="btn-link" rel="prev">← {{ Months::label($before) }}</a>
    <strong class="text-center">{{ Months::label($month) }}</strong>
    @if ($next <= Months::now())<a href="{{ $go($next) }}" class="btn-link" rel="next">{{ Months::label($next) }} →</a>@else<span class="w-16"></span>@endif
</nav>
