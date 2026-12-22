{{-- M79.05 Salary sheets (/panel/payroll). Needs $runs, $months (2026-12 => is the attendance closed). Added by hand (batch 19). --}}
@php use App\Modules\Hr\Support\MonthClose; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('payroll.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('payroll.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('payroll.intro') }}</p>
    @include('hr::partials.nav', ['at' => 'payroll'])
    @error('month')<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror

    @allowed('hr.salary.manage')
        <section class="card mb-4" aria-labelledby="make-title">
            <h2 id="make-title" class="mb-2 font-semibold">{{ __('payroll.run.make') }}</h2>
            @if ($months === [])
                <p class="text-sm text-gray-600">{{ __('payroll.run.all_made') }}</p>
            @else
                <ul class="space-y-2">
                    @foreach ($months as $month => $closed)
                        <li class="flex flex-wrap items-center gap-3 text-sm"><span class="w-20 font-medium">{{ MonthClose::label($month) }}</span>
                            @if ($closed)
                                <form method="POST" action="{{ route('panel.payroll.store') }}">@csrf<input type="hidden" name="month" value="{{ $month }}"><button type="submit" class="btn-primary !py-1">{{ __('payroll.run.make_do') }}</button></form>
                            @else
                                <span class="text-gray-600">{{ __('payroll.run.not_closed') }}</span>@if (Access::allows('hr.attendance.view'))<a href="{{ route('panel.hr_attendance.month', ['month' => $month]) }}" class="btn-link">{{ __('payroll.run.close') }}</a>@endif
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endallowed

    @if ($runs->isEmpty())
        <p class="card text-gray-600">{{ __('payroll.run.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('payroll.sheet.items') }}</th><th class="text-right">{{ __('payroll.sheet.people') }}</th><th class="text-right">{{ __('payroll.sheet.gross') }}</th><th class="text-right">{{ __('payroll.sheet.net') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($runs as $run)
                        <tr><td><a href="{{ route('panel.payroll.show', $run) }}" class="font-medium text-gray-900 hover:underline">{{ $run->title() }}</a> @include('payroll::partials.state', ['state' => $run->state])<span class="block text-xs text-gray-500">{{ __('payroll.kinds.'.$run->kind) }} · {{ MonthClose::label($run->month) }}</span></td>
                            <td class="text-right">{{ Display::number($run->people) }}</td><td class="text-right whitespace-nowrap">{{ Money::show($run->gross_paisa) }}</td><td class="text-right whitespace-nowrap font-medium">{{ Money::show($run->net_paisa) }}</td><td class="text-right"><a href="{{ route('panel.payroll.show', $run) }}" class="btn-link">{{ __('payroll.run.open') }}</a></td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $runs->links() }}</div>
    @endif
</x-layouts.panel>
