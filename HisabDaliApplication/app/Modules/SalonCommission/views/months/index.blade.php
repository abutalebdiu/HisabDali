{{-- M42.04 The commission of a month (/panel/salon_commission): a card for each person, then closing. Needs $month, $closed, $rows, $total, $hasRules, $anyStaff, $mayClose, $passed, $mayOpen, $nameless, $owed, $formats. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $sum = fn (int $p) => $p < 0 ? Money::signed($p) : Money::show($p); @endphp
<x-layouts.panel :title="__('salon_commission.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_commission.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('salon_commission.month.intro') }}</p>
    @include('salon_commission::partials.nav', ['at' => 'month'])
    @include('vehicle_costs::partials.month', ['go' => fn (string $m) => route('panel.salon_commission.index', ['month' => $m])])
    @foreach (['form', 'month', 'reason'] as $field)@error($field)<p class="card error mb-3" role="alert">{{ $message }}</p>@enderror @endforeach

    @if (! $anyStaff)<p class="card mb-3 text-sm">{{ __('salon_commission.month.no_staff') }} @allowed('service.salon.service.manage')<a href="{{ route('panel.salon_services.staff.create') }}" class="btn-link">{{ __('salon_commission.month.add_staff') }}</a>@endallowed</p>
    @elseif (! $hasRules)<p class="card mb-3 text-sm">{{ __('salon_commission.month.no_rules') }} @allowed('service.salon.commission.manage')<a href="{{ route('panel.salon_commission.rules') }}" class="btn-link">{{ __('salon_commission.month.add_rule') }}</a>@endallowed</p>@endif
    @if ($nameless > 0)<p class="card mb-3 text-sm text-amber-800">{{ __('salon_commission.month.nameless', ['count' => Display::number($nameless)]) }} @allowed('service.salon.bill.create')<a href="{{ route('panel.salon_bills.staff.index') }}" class="btn-link">{{ __('salon_commission.month.nameless_link') }}</a>@endallowed</p>@endif
    @if ($owed > 0)<p class="card mb-3 text-sm">{{ __('salon_commission.month.owed', ['sum' => Money::show($owed)]) }} <a href="{{ route('panel.salon_commission.payments') }}" class="btn-link">{{ __('salon_commission.nav.payments') }}</a></p>@endif

    <p class="mb-3 text-sm text-gray-600">{{ $closed ? __('salon_commission.month.closed_by', ['name' => $closed->closer?->name ?? '', 'day' => Display::date($closed->created_at->setTimezone('Asia/Dhaka'))]) : __($passed ? 'salon_commission.month.passed' : 'salon_commission.month.open') }}</p>
    @if ($rows === [])<p class="card text-gray-600">{{ __('salon_commission.month.none') }}</p>
    @else
        <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($rows as $r)
                <li><a href="{{ route('panel.salon_commission.show', [$r['staff_id'], 'month' => $month]) }}" class="card block !p-4 hover:bg-emerald-50">
                    <span class="flex items-start justify-between gap-3"><span class="font-semibold text-emerald-800">{{ $r['name'] }}</span><span class="shrink-0 text-lg font-semibold">{{ $sum($r['total']) }}</span></span>
                    <span class="mt-1 block text-sm text-gray-600">{{ __('salon_commission.month.works', ['count' => Display::number($r['count']), 'net' => Money::show($r['net'])]) }}</span>
                    @foreach (['goods', 'back', 'changes', 'carried'] as $k)@if ($r[$k] !== 0)<span class="block text-xs text-gray-600">{{ __('salon_commission.columns.'.$k) }}: {{ $sum($r[$k]) }}</span>@endif @endforeach
                    <span class="mt-1 block text-xs text-gray-500">{{ __('salon_commission.by.'.$r['by']) }}</span>
                    @if ($r['in_salary'] !== null)<span @class(['block text-xs', 'text-amber-800' => $r['in_salary'] !== $r['total'], 'text-gray-600' => $r['in_salary'] === $r['total']])>{{ __($r['in_salary'] === $r['total'] ? 'salon_commission.month.in_salary' : 'salon_commission.month.in_salary_other', ['sum' => Money::show($r['in_salary'])]) }}</span>@endif
                </a></li>
            @endforeach
        </ul>
        <p class="mt-3 text-right font-semibold">{{ __('salon_commission.columns.all') }}: {{ $sum($total) }}</p>
        @include('fuel_logs::partials.formats', ['url' => fn (string $f) => route('panel.salon_commission.index', ['month' => $month, 'export' => $f])])
    @endif

    @allowed('service.salon.commission.manage')
        @if ($mayClose)
            <form method="POST" action="{{ route('panel.salon_commission.close') }}" class="card mt-4 max-w-2xl space-y-3">@csrf
                <input type="hidden" name="month" value="{{ $month }}"><input type="hidden" name="seen" value="{{ $total }}">
                <h2 class="font-semibold">{{ __('salon_commission.month.close') }}</h2><p class="text-sm text-gray-600">{{ __('salon_commission.month.close_help') }}</p>
                <p class="text-sm">{{ __('salon_commission.month.close_sum', ['sum' => $sum($total)]) }}</p>
                <button type="submit" class="btn-primary">{{ __('salon_commission.month.close') }}</button>
            </form>
        @elseif ($closed === null && ! $passed)<p class="mt-4 text-sm text-gray-600">{{ __('salon_commission.month.close_from') }}</p>
        @elseif ($mayOpen)
            <details class="card mt-4 max-w-2xl"><summary class="cursor-pointer font-semibold">{{ __('salon_commission.month.reopen') }}</summary>
                <form method="POST" action="{{ route('panel.salon_commission.open', $closed) }}" class="mt-3 space-y-3" novalidate>@csrf
                    <p class="text-sm text-gray-600">{{ __('salon_commission.month.reopen_help') }}</p>
                    <x-form.text name="reason" :label="__('salon_commission.fields.reason')" maxlength="250" required />
                    <button type="submit" class="btn-secondary">{{ __('salon_commission.month.reopen') }}</button>
                </form></details>
        @endif
    @endallowed
</x-layouts.panel>
