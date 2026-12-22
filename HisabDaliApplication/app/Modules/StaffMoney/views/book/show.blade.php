{{-- M79.09 The statement of one employee (/panel/staff_book/{employee}). Needs $employee, $from, $to, $book, $owed, $out, $advances, $left, $loose. Added by hand (batch 19). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $pay = Access::allows('hr.salary.pay'); $q = ['from' => $from, 'to' => $to]; @endphp
<x-layouts.panel :title="$employee->displayName().' · '.__('staff_money.title')">
    <a href="{{ route('panel.staff_book.index') }}" class="btn-link !px-0">← {{ __('staff_money.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $employee->displayName() }}</h1><p class="text-sm text-gray-600">{{ Display::digits($employee->number) }}@if ($employee->post) · {{ $employee->post->name }}@endif</p></div>
        <div class="flex flex-wrap gap-2">
            @if ($pay)<a href="{{ route('panel.staff_advances.create', ['employee' => $employee->id]) }}" class="btn-secondary">{{ __('staff_advances.new') }}</a><a href="{{ route('panel.staff_payments.create', ['employee' => $employee->id]) }}" class="btn-primary">{{ __('staff_money.pay') }}</a>@endif
        </div>
    </div>
    @include('staff_money::partials.figures', ['mine' => false])
    @if ($loose !== 0)
        <p class="card mb-4 text-sm text-amber-900">{{ __($loose > 0 ? 'staff_money.loose' : 'staff_money.loose_less', ['amount' => Money::show($loose)]) }} @if ($pay && $loose > 0)<a href="{{ route('panel.staff_advances.create', ['employee' => $employee->id]) }}#before" class="btn-link !px-0">{{ __('staff_advances.adopt.do') }}</a>@endif</p>
    @endif
    @if ($advances->isNotEmpty())
        <section class="card mb-4 text-sm" aria-labelledby="adv-title"><h2 id="adv-title" class="mb-2 font-semibold">{{ __('staff_advances.title') }}</h2>
            @foreach ($advances->filter(fn ($a) => $left[(string) $a->id] > 0) as $advance)<p class="border-t border-gray-100 py-1.5 first:border-0"><a href="{{ route('panel.staff_advances.show', $advance) }}" class="btn-link !px-0">{{ Display::digits($advance->number) }}</a> · {{ Display::date($advance->given_on) }} · {{ Money::show($advance->amount_paisa) }} · {{ __('staff_advances.left') }} <span class="font-medium">{{ Money::show($left[(string) $advance->id]) }}</span></p>@endforeach</section>
    @endif
    <form method="GET" action="{{ route('panel.staff_book.show', $employee) }}" class="card mb-4 flex flex-wrap items-end gap-3">
        <div><label for="from" class="label">{{ __('staff_money.from') }}</label><input type="date" id="from" name="from" value="{{ $from }}" class="input"></div>
        <div><label for="to" class="label">{{ __('staff_money.to') }}</label><input type="date" id="to" name="to" value="{{ $to }}" class="input"></div>
        <button type="submit" class="btn-secondary">{{ __('hr_attendance.open') }}</button>
        <a href="{{ route('panel.staff_book.show', [$employee] + $q + ['print' => 1]) }}" class="btn-secondary">{{ __('staff_money.print') }}</a>
        <a href="{{ route('panel.staff_book.statement.csv', [$employee] + $q) }}" class="btn-secondary">CSV</a>
    </form>
    <h2 class="mb-2 font-semibold">{{ __('staff_money.statement') }}</h2>
    <div class="card overflow-x-auto p-0">@include('staff_money::partials.statement')</div>
    <p class="help">{{ __('staff_money.books') }}</p>
</x-layouts.panel>
