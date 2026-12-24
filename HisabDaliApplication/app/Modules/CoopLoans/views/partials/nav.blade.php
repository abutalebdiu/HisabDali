{{-- M49.03 Links between the pages of members' loans. Needs $at (loans, sheet, report, settings). Added by hand (batch 30). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter(['loans' => ['panel.coop_loans.index', 'loan.view'], 'sheet' => ['panel.coop_loans.sheet', 'loan.record'], 'report' => ['panel.coop_loans.report', 'loan.view'], 'settings' => ['panel.coop_loans.settings', 'loan.manage']], fn (array $l) => Access::allows('community.association.'.$l[1]));
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('coop_loans.title') }}">
    @foreach ($links as $key => [$route])
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('coop_loans.nav.'.$key) }}</a>
    @endforeach
</nav>
