{{-- M56.01 One bill: when, how much, what was paid before, stop. Needs what MyBillController::show gives. Added by hand (batch 34). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable;
    $day = Display::number($bill->day_of_month ?? 0); $color = ['due' => 'text-amber-800', 'overdue' => 'text-red-700', 'paid' => 'text-emerald-700', 'skipped' => 'text-gray-600'];
    $when = $bill->frequency === 'every_n_days' ? __('recurring_bills.when_days', ['n' => Display::number((int) $bill->interval_days)]) : __('my_bills.when.'.$bill->frequency, ['day' => $day, 'month' => $bill->month_of_year ? __('recurring_bills.months.'.$bill->month_of_year) : '']);
@endphp
<x-layouts.panel :title="$bill->name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.my_bills.index') }}" class="btn-link !px-0">← {{ __('my_bills.title') }}</a></p>
    <section class="card mb-4 max-w-2xl">
        <p class="text-sm text-gray-600">{{ \Illuminate\Support\Facades\Lang::has('my_bills.kinds.'.$bill->bill_kind) ? __('my_bills.kinds.'.$bill->bill_kind) : __('recurring_bills.options.bill_kind.'.$bill->bill_kind) }}</p><h1 class="text-xl font-semibold sm:text-2xl">{{ $bill->name }}</h1>
        <p class="mt-2">{{ $when }}, @if ($bill->isFixed()){{ Money::show((int) $bill->amount_paisa) }}@else{{ __('my_bills.form.variable') }}@if ($bill->estimated_paisa) ({{ __('my_bills.about') }} {{ Money::show((int) $bill->estimated_paisa) }})@endif @endif</p>
        <p class="help mt-1">@if (! $bill->active){{ __('my_bills.stopped_help') }}@else{{ (int) $bill->ahead_days + (int) $bill->remind_before_days > 0 ? __('my_bills.reminds', ['n' => Display::number((int) $bill->ahead_days + (int) $bill->remind_before_days)]) : __('my_bills.reminds_day') }}@if ($next) {{ __('my_bills.next', ['day' => Display::date(CarbonImmutable::parse($next))]) }}@endif @endif</p>
        @if ($manage)<div class="mt-4 flex flex-wrap gap-2"><a href="{{ route($simple ? 'panel.my_bills.edit' : 'panel.recurring_bills.edit', $bill) }}" class="btn-secondary">{{ __('ui.edit') }}</a><form method="POST" action="{{ route('panel.my_bills.active', $bill) }}">@csrf<input type="hidden" name="on" value="{{ $bill->active ? 0 : 1 }}"><button type="submit" class="btn-secondary">{{ __('my_bills.'.($bill->active ? 'stop' : 'go_on')) }}</button></form></div>@endif
    </section>
    <section class="max-w-2xl"><h2 class="mb-1 font-semibold">{{ __('my_bills.history') }}</h2>
        @if ($runs->isEmpty())<p class="card text-gray-600">{{ __('my_bills.no_history') }}</p>@else
            <ul class="card divide-y divide-gray-100 !p-0">@foreach ($runs as $run)<li class="px-4 py-3">
                <div class="flex justify-between gap-3"><span>{{ Display::date($run->last_date) }}<span class="block text-sm {{ $color[$run->status] ?? '' }}">{{ __('my_bills.status.'.$run->status) }}@if ($run->paid_on), {{ Display::date($run->paid_on) }}@endif</span></span>
                    <span class="shrink-0 text-right">@if ((int) $run->paid_paisa > 0){{ Money::show((int) $run->paid_paisa) }}@elseif ($run->isOpen() && $run->amount_paisa !== null){{ Money::show((int) $run->amount_paisa) }}@endif @if ($vouchers && $run->paidVoucher?->isPosted())<x-book-link :voucher="$run->paidVoucher" hide class="block text-sm underline">{{ __('my_bills.entry') }}</x-book-link>@endif</span></div>
                @if ($manage && $run->isOpen())<div class="mt-2 flex flex-wrap gap-2"><a href="{{ route('panel.my_bills.runs.pay', $run) }}" class="btn-primary">{{ __('my_bills.paid') }}</a>@if ((int) $run->paid_paisa === 0 && $run->bill_voucher_id === null)<form method="POST" action="{{ route('panel.my_bills.runs.skip', $run) }}">@csrf<button type="submit" class="btn-secondary">{{ __('my_bills.skip') }}</button></form>@endif</div>@endif
                @include('documents::partials.record_photos', ['record' => $run, 'photoList' => $photos->get((string) $run->getKey(), collect()), 'photoInside' => true])
            </li>@endforeach</ul><p class="help mt-2">{{ __('my_bills.wrong') }}</p>@endif
    </section>
</x-layouts.panel>
