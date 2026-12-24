{{-- M49 Links between the pages of an association. Needs $at (members, shares, groups, settings, savings, passbook, profit, report). Added by hand (batch 30). --}}
@php
    use App\Support\Access\Access; use Illuminate\Support\Facades\Route;
    $links = array_filter([
        'members' => ['panel.coop_members.index', 'member.view'], 'shares' => ['panel.coop_members.shares', 'member.view'], 'savings' => ['panel.coop_savings.index', 'saving.view'], 'passbook' => ['panel.coop_passbook.index', 'passbook.view'],
        'profit' => ['panel.coop_profit.index', 'profit.view'],
        'report' => ['panel.coop_report.index', 'passbook.view'], 'groups' => ['panel.coop_members.groups', 'member.manage'], 'settings' => ['panel.coop_members.settings', 'share.manage'],
    ], fn (array $l) => Route::has($l[0]) && Access::allows('community.association.'.$l[1]));
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('coop_members.nav.label') }}">
    @foreach ($links as $key => [$route])
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('coop_members.nav.'.$key) }}</a>
    @endforeach
</nav>
