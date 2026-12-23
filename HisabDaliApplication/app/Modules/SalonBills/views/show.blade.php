{{-- M42.03 One bill (/panel/salon_bills/{id}): lines with who did them, money, receipt, cancelling. Needs $bill, $staff, $block. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\SalonBills\Support\BillForm; use App\Support\Access\Access; use App\Support\Display;
    $paid = $bill->voucher->lines->where('line_kind', 'payment'); $due = $bill->total_paisa - $bill->package_paisa - (int) $paid->sum('amount_paisa');
    $may = $bill->stands() && Access::allows('service.salon.bill.create'); $en = app()->getLocale() === 'en';
@endphp
<x-layouts.panel :title="Display::digits($bill->number())">
    <p class="mb-2 text-sm"><a href="{{ route('panel.salon_bills.index', ['day' => $bill->dayString()]) }}" class="btn-link !px-0">← {{ __('salon_bills.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold tabular-nums sm:text-2xl">{{ Display::digits($bill->number()) }}@unless ($bill->stands()) <span class="rounded-full bg-red-50 px-2 py-0.5 text-sm font-normal text-red-800">{{ __('salon_bills.reversed') }}</span>@endunless</h1>
            <p class="text-gray-700">{{ $bill->customerLabel() }} · {{ Display::date($bill->day) }}</p></div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.salon_bills.receipt', $bill) }}" class="btn-secondary">{{ __('salon_bills.show.receipt') }}</a>
            <a href="{{ route('panel.salon_bills.receipt', [$bill, 'staff' => 1]) }}" class="btn-secondary">{{ __('salon_bills.show.receipt_staff') }}</a>
            @allowed('service.salon.bill.create')<a href="{{ route('panel.salon_bills.create') }}" class="btn-primary">{{ __('salon_bills.show.next') }}</a>@endallowed
        </div>
    </div>

    <section class="card mb-4 max-w-3xl">
        @include('salon_bills::partials.figures', ['f' => BillForm::figures($bill)])
        <dl class="mt-1 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-sm">
            @foreach ($paid as $line)<dt class="text-gray-600">{{ __('salon_bills.figures.paid', ['account' => $en ? $line->account?->name_en : $line->account?->name_bn]) }}</dt><dd class="text-right tabular-nums">{{ Money::show((int) $line->amount_paisa) }}</dd>@endforeach
            @if ($bill->change_paisa > 0)<dt class="text-gray-600">{{ __('salon_bills.figures.change') }}</dt><dd class="text-right tabular-nums">{{ Money::show($bill->change_paisa) }}</dd>@endif
            @if ($due > 0)<dt class="font-medium text-rose-700">{{ __('salon_bills.figures.due') }}</dt><dd class="text-right font-medium tabular-nums text-rose-700">{{ Money::show($due) }}</dd>@endif
        </dl>
        <p class="mt-3 text-xs text-gray-600">{{ __('salon_bills.show.made', ['name' => $bill->creator?->name ?? '-', 'time' => Display::digits($bill->created_at->timezone('Asia/Dhaka')->format('d-m-Y H:i'))]) }}@if ($bill->source === 'pos') {{ __('salon_bills.show.pos') }}@endif</p>
        <p class="mt-2 flex flex-wrap gap-4 text-sm">
            @allowed('core.sales.sale.view')<a href="{{ route('panel.sales.show', $bill->voucher_id) }}" class="underline">{{ __('salon_bills.show.sale') }}</a>@endallowed
            @if ($bill->appointment_id && Route::has('panel.appointments.show'))@allowed('service.salon.appointment.view')<a href="{{ route('panel.appointments.show', $bill->appointment_id) }}" class="underline">{{ __('salon_bills.show.visit') }}</a>@endallowed @endif
        </p>
    </section>

    @if ($may && $staff !== [])
        <section class="card mb-4 max-w-3xl">
            <h2 class="font-semibold">{{ __('salon_bills.staff') }}</h2>
            @error('staff')<p class="error">{{ $message }}</p>@enderror
            <ul class="divide-y divide-gray-100">
                @foreach ($bill->lines->filter->isService() as $line)
                    <li class="py-2"><form method="POST" action="{{ route('panel.salon_bills.staff.line', $line) }}" class="flex flex-wrap items-center gap-2">@csrf
                        <span class="min-w-0 basis-full text-sm sm:flex-1 sm:basis-auto">{{ $line->name }}</span>
                        <select name="staff_id" class="input max-w-[14rem] flex-1" aria-label="{{ __('salon_bills.staff') }}"><option value="">{{ __('salon_bills.staff_none') }}</option>@foreach ($staff as $id => $one)<option value="{{ $id }}" @selected((string) $line->staff_id === (string) $id)>{{ $one }}</option>@endforeach</select>
                        <button type="submit" class="btn-secondary">{{ __('salon_bills.show.save_staff') }}</button></form></li>
                @endforeach
            </ul>
        </section>
    @endif

    @include('salon_supplies::partials.bill')
    @if ($bill->stands() && $block === null && Access::allows('core.sales.sale.reverse'))
        <details class="card max-w-3xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-semibold">{{ __('salon_bills.show.undo') }}</summary>
            <p class="mt-2 text-sm text-gray-600">{{ __('salon_bills.show.undo_help') }}</p>
            <form method="POST" action="{{ route('panel.salon_bills.reverse', $bill) }}" class="mt-3 grid gap-3" novalidate>@csrf
                <x-form.text name="reason" :label="__('salon_bills.show.undo_reason')" maxlength="250" required />
                <div><button type="submit" class="btn-danger">{{ __('salon_bills.show.undo') }}</button></div>
            </form>
        </details>
    @elseif (! $bill->stands() && $bill->voucher->reversal_reason)<p class="card max-w-3xl text-sm text-gray-700">{{ __('salon_bills.show.undo_reason') }}: {{ $bill->voucher->reversal_reason }}</p>@endif
</x-layouts.panel>
