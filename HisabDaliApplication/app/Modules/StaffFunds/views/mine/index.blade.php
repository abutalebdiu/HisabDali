{{-- M79.10 My provident fund and tax (/panel/my_fund), for an employee with a login. Needs $me, $set, $book, $member, $percent, $taxes. Added by hand (batch 26). --}}
@php use App\Modules\Hr\Support\MonthClose; use App\Modules\Ledger\Support\Money; use App\Modules\StaffFunds\Support\PfBook; use App\Support\Display; @endphp
<x-layouts.panel :title="__('staff_funds.mine.title')">
    <a href="{{ route('panel.my_salary.index') }}" class="btn-link !px-0">← {{ __('staff_money.mine.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('staff_funds.mine.title') }}</h1>
    <p class="mb-4 mt-1 text-sm text-gray-600">{{ $me->displayName() }} · {{ Display::digits($me->number) }}. {{ __('staff_funds.mine.intro') }}</p>
    <h2 class="mb-1 font-semibold">{{ __('staff_funds.pf.title') }}</h2>
    @if ($member && (int) $set['pf_on'] === 1)<p class="mb-2 text-sm text-gray-600">{{ __('staff_funds.mine.member', ['day' => Display::date($member->from_on), 'own' => PfBook::percent($set['pf_own_bp']), 'business' => PfBook::percent($set['pf_business_bp'])]) }} {{ __('staff_funds.pf.vested', ['percent' => Display::number($percent)]) }}</p>@endif
    <div class="card overflow-x-auto p-0">@include('staff_funds::pf._statement')</div>
    <h2 class="mb-2 mt-6 font-semibold">{{ __('staff_funds.mine.tax') }}</h2>
    @if ($taxes->isEmpty())<p class="card !mt-0 text-sm text-gray-600">{{ __('staff_funds.mine.no_tax') }}</p>
    @else<div class="card !mt-0 max-w-xl overflow-x-auto p-0"><table class="table text-sm"><tbody>@foreach ($taxes as $row)<tr><td>{{ MonthClose::label($row->month) }}</td><td class="whitespace-nowrap text-right">{{ Money::show($row->tax_paisa) }}</td></tr>@endforeach</tbody></table></div>@endif
    <p class="help">{{ __('staff_funds.mine.wrong') }}</p>
</x-layouts.panel>
