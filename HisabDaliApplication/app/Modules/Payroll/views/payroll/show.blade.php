{{-- M79.05 One sheet (/panel/payroll/{id}). Needs $run, $lines, $paid (employee id => paisa), $look, $needsOther, $payBy. Added by hand (batch 19). --}}
@php
    use App\Modules\Hr\Support\Employees; use App\Modules\Ledger\Support\Money; use App\Modules\Payroll\Support\PayrollSettings; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $day = fn ($at) => Display::date($at->copy()->timezone('Asia/Dhaka'));
    $open = $run->isOpen();
    $manage = Access::allows('hr.salary.manage');
    $approve = Access::allows('hr.salary.approve');
    $paidSum = array_sum($paid);
@endphp
<x-layouts.panel :title="$run->title()">
    <a href="{{ route('panel.payroll.index') }}" class="btn-link !px-0">← {{ __('payroll.title') }}</a>
    <div class="mb-3 mt-1 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ $run->title() }} @include('payroll::partials.state', ['state' => $run->state])</h1>
        <div class="flex flex-wrap gap-2">
            @if ($run->isApproved())
                @if (Access::allows('hr.salary.pay') && $paidSum < $run->net_paisa)<a href="{{ route('panel.staff_payments.create', ['run' => $run->id]) }}" class="btn-primary">{{ __('payroll.run.pay') }}</a>@endif
                <a href="{{ route('panel.payroll.slips', $run) }}" class="btn-secondary">{{ __('payroll.run.slips') }}</a>
                @if ($approve)<a href="{{ route('panel.payroll.sms', $run) }}" class="btn-secondary">{{ __('payroll.run.sms') }}</a>@endif
            @endif
            <a href="{{ route('panel.payroll.show', [$run, 'print' => 1]) }}" class="btn-secondary">{{ __('payroll.run.print') }}</a>
            <a href="{{ route('panel.payroll.csv', $run) }}" class="btn-secondary">{{ __('payroll.run.csv') }}</a>
        </div>
    </div>
    @foreach (['run', 'month', 'looked', 'reason', 'version'] as $field) @error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach

    <dl class="mb-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3 lg:grid-cols-6">
        @foreach (['people' => Display::number($run->people), 'gross' => Money::show($run->gross_paisa), 'cut' => Money::show($run->cut_paisa)] + ($run->kept_paisa ? ['kept' => Money::show($run->kept_paisa)] : []) + ['advance' => Money::show($run->advance_paisa), 'net' => Money::show($run->net_paisa)] + ($run->isApproved() ? ['paid' => Money::show($paidSum)] : []) as $key => $value)
            <div class="rounded-lg border border-gray-200 bg-white px-3 py-2"><dt class="text-xs text-gray-500">{{ __('payroll.sheet.'.$key) }}</dt><dd class="text-lg font-semibold">{{ $value }}</dd></div>
        @endforeach
    </dl>
    <p class="mb-1 text-sm text-gray-600">{{ __('payroll.run.by', ['name' => $run->maker?->name ?? '—']) }}@if ($run->checked_at) · {{ __('payroll.run.checked_by', ['name' => $run->checker?->name ?? '—', 'day' => $day($run->checked_at)]) }}@endif @if ($run->approved_at) · {{ __('payroll.run.approved_by', ['name' => $run->approver?->name ?? '—', 'day' => $day($run->approved_at)]) }} · {{ __('payroll.run.in_books', ['day' => Display::date($run->entry_date)]) }}@endif</p>
    @if ($run->reversed_at)<p class="mb-1 text-sm text-rose-800">{{ __('payroll.run.reversed_why', ['reason' => $run->reverse_reason]) }}</p>@endif
    @if ($payBy && $run->state !== 'reversed')<p class="mb-1 text-sm text-gray-600">{{ __('payroll.run.pay_by', ['day' => Display::date(Carbon::parse($payBy)), 'count' => Display::number(PayrollSettings::of($business)['pay_within_days'])]) }}</p>@endif
    <p class="mb-4 text-xs text-gray-500">{{ __('payroll.rounding') }}</p>

    <div class="card overflow-x-auto p-0">
        <table class="table">
            <thead><tr><th>{{ __('payroll.sheet.name') }}</th><th class="text-right">{{ __('payroll.sheet.gross') }}</th><th class="text-right">{{ __('payroll.sheet.cut') }}</th>@if ($run->kept_paisa)<th class="text-right">{{ __('payroll.sheet.kept') }}</th>@endif<th class="text-right">{{ __('payroll.sheet.advance') }}</th><th class="text-right">{{ __('payroll.sheet.net') }}</th>@if ($run->isApproved())<th class="text-right">{{ __('payroll.sheet.paid') }}</th>@endif<th></th></tr></thead>
            <tbody>
                @foreach ($lines as $line)
                    <tr>
                        <td><a href="{{ route('panel.payroll.line', [$run, $line]) }}" class="font-medium text-gray-900 hover:underline">{{ $line->name }}</a><span class="block text-xs text-gray-500">{{ Display::digits($line->number) }}@if ($line->post) · {{ $line->post }}@endif</span>@if ($open)@include('payroll::partials.warnings')@endif</td>
                        <td class="text-right whitespace-nowrap">{{ Money::show($line->gross_paisa) }}</td><td class="text-right whitespace-nowrap">{{ $line->cut_paisa ? Money::show($line->cut_paisa) : '—' }}</td>@if ($run->kept_paisa)<td class="text-right whitespace-nowrap">{{ $line->kept_paisa ? Money::show($line->kept_paisa) : '—' }}</td>@endif<td class="text-right whitespace-nowrap">{{ $line->advance_paisa ? Money::show($line->advance_paisa) : '—' }}</td><td class="text-right whitespace-nowrap font-medium">{{ Money::show($line->net_paisa) }}</td>
                        @if ($run->isApproved())<td class="text-right whitespace-nowrap">{{ ($paid[(string) $line->employee_id] ?? 0) > 0 ? Money::show($paid[(string) $line->employee_id]) : '—' }}</td>@endif
                        <td class="text-right"><a href="{{ route('panel.payroll.line', [$run, $line]) }}" class="btn-link">{{ __('payroll.run.open') }}</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($open && $manage)
        <section class="mt-4 flex flex-wrap items-center gap-2">
            @if ($run->state === 'draft')<form method="POST" action="{{ route('panel.payroll.check', $run) }}">@csrf<input type="hidden" name="version" value="{{ $run->version }}"><button type="submit" class="btn-primary">{{ __('payroll.run.check') }}</button></form>@endif
            <form method="POST" action="{{ route('panel.payroll.work', $run) }}">@csrf<button type="submit" class="btn-secondary">{{ __('payroll.run.work') }}</button></form>
            <form method="POST" action="{{ route('panel.payroll.drop', $run) }}">@csrf @method('DELETE')<button type="submit" class="btn-link text-red-700">{{ __('payroll.run.drop') }}</button></form>
        </section>
    @endif

    @if ($run->state === 'checked' && $approve)
        <section class="card mt-4 max-w-3xl" aria-labelledby="approve-title">
            <h2 id="approve-title" class="font-semibold">{{ __('payroll.run.approve') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('payroll.run.approve_help') }}</p>
            @if ($needsOther)
                <p class="mt-2 text-sm text-amber-800">{{ __('payroll.run.other_person') }}</p>
            @else
                <form method="POST" action="{{ route('panel.payroll.approve', $run) }}" class="mt-3 space-y-3">@csrf<input type="hidden" name="version" value="{{ $run->version }}">
                    @if ($look > 0)
                        <p class="text-sm text-amber-800">{{ __('payroll.run.look', ['count' => Display::number($look)]) }}</p>
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="looked" value="1" class="h-5 w-5 rounded border-gray-300"> {{ __('payroll.run.looked') }}</label>
                    @endif
                    <button type="submit" class="btn-primary">{{ __('payroll.run.approve') }}</button>
                </form>
            @endif
        </section>
    @endif

    @if ($run->isApproved() && $approve)
        <details class="card mt-4 max-w-3xl" @if ($errors->has('reason')) open @endif>
            <summary class="cursor-pointer font-semibold">{{ __('payroll.run.reverse') }}</summary>
            <p class="mt-1 text-sm text-gray-600">{{ __('payroll.run.reverse_help') }}</p>
            <form method="POST" action="{{ route('panel.payroll.reverse', $run) }}" class="mt-3 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.text name="reason" :label="__('payroll.fields.reason')" maxlength="200" required /><button type="submit" class="btn-danger">{{ __('payroll.run.reverse') }}</button></form>
        </details>
    @endif
</x-layouts.panel>
