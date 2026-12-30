{{-- M81.16 One office for a provider: its open bills, money taken for several at once, paying monthly. Needs $row (ServiceOffice), $bills, $term, $standing (paisa on the monthly account) and $payments. Added by hand (batch 48). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBills\Support\Bills; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Str;
    $t = fn (string $k, array $v = []) => __('service_offices.panel.'.$k, $v); $f = fn (string $k) => __('service_offices.fields.'.$k); $left = (int) $bills->sum(fn ($b) => $b->left()); $taka = fn (int $p) => preg_replace('/\.00$/', '', Money::toTaka($p)); $live = $term !== null && $term->state !== 'off';
@endphp
<x-layouts.panel :title="$row->name">
    <a href="{{ route('panel.service_offices.index') }}" class="btn-link !px-0">← {{ $t('title') }}</a>
    <h1 class="mb-4 mt-2 flex flex-wrap items-center gap-3 text-xl font-semibold sm:text-2xl">{{ $row->name }} @if ($row->isChecked())@include('service_offices::partials.mark')@endif</h1>
    @foreach (array_unique($errors->all()) as $message)<p class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@endforeach
    <div class="max-w-3xl space-y-4">
        <section class="card">
            <h2 class="font-semibold">{{ $t('open') }}</h2>
            @if ($bills->isEmpty())
                <p class="mt-2 text-sm text-gray-600">{{ $t('open_none') }}</p>
            @else
                <ul class="mt-2 text-sm">@foreach ($bills as $bill)<li class="flex justify-between gap-3 border-t border-gray-100 py-2"><a href="{{ route('panel.service_bookings.show', $bill->booking->number) }}#bill" class="min-w-0 text-emerald-700 hover:underline">{{ Display::digits($bill->number) }}, {{ $bill->booking->words() }}<span class="block text-xs text-gray-600">{{ $bill->booking->officePlace?->label }} · {{ Display::date($bill->issued_at->copy()->timezone('Asia/Dhaka')) }}@if ($bill->pay_by) · {{ __('service_offices.bills.pay_by', ['date' => Display::date($bill->pay_by)]) }}@endif</span></a><span class="whitespace-nowrap font-medium">{{ Money::show($bill->left()) }}</span></li>@endforeach</ul>
                <p class="flex justify-between border-t border-gray-300 pt-2 font-semibold"><span>{{ __('service_offices.bills.sum') }}</span><span>{{ Money::show($left) }}</span></p>
                @allowed('commerce.service.bill.take')
                    <form method="POST" action="{{ route('panel.service_offices.take', $row) }}" class="mt-4 space-y-3 rounded-xl bg-gray-50 p-4" novalidate>
                        @csrf
                        <input type="hidden" name="form_key" value="{{ old('form_key', (string) Str::uuid()) }}">
                        <h3 class="font-medium">{{ $t('take') }}</h3>
                        <x-form.number name="amount" :label="$f('amount')" :value="$taka($left)" required :help="$t('take_help', ['left' => Money::show($left)])" class="h-12 text-lg" />
                        <fieldset><legend class="label">{{ $f('method') }}</legend><div class="grid grid-cols-3 gap-2">@foreach (Bills::METHODS as $way)<label class="flex h-12 cursor-pointer items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-2 text-sm font-medium has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="radio" name="method" value="{{ $way }}" @checked(old('method', 'cash') === $way)> {{ __('service_bill.methods.'.$way) }}</label>@endforeach</div></fieldset>
                        <x-form.text name="reference" :label="$f('reference')" maxlength="60" />
                        <button type="submit" class="btn-primary h-12 w-full text-base sm:w-auto">{{ $t('take_button') }}</button>
                    </form>
                @endallowed
            @endif
        </section>
        @if ($payments->isNotEmpty())
            <section class="card">
                <h2 class="font-semibold">{{ $t('receipts') }}</h2>
                @foreach ($payments as $payment)
                    <div class="mt-2 border-t border-gray-100 pt-2 text-sm">
                        <p class="flex justify-between gap-3"><span><a href="{{ route('panel.service_offices.receipt', [$row, $payment]) }}" class="text-emerald-700 hover:underline">{{ $t('receipt') }} {{ Display::digits($payment->number) }}</a><span class="block text-xs text-gray-600">{{ W::time($payment->taken_at) }} · {{ __('service_bill.methods.'.$payment->method) }} · {{ $payment->undone_at ? $t('undone') : $t('share_count', ['count' => Display::number($payment->shares_count)]) }}</span></span><span @class(['whitespace-nowrap font-medium', 'text-gray-400 line-through' => $payment->undone_at])>{{ Money::show($payment->amount_paisa) }}</span></p>
                        @if (! $payment->undone_at && Access::allows('commerce.service.bill.take'))
                            <details class="mt-1"><summary class="cursor-pointer text-xs text-gray-600">{{ $t('undo') }}</summary><form method="POST" action="{{ route('panel.service_offices.undo', [$row, $payment]) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.text name="why" id="why_{{ $payment->id }}" :label="$f('why')" required maxlength="250" /><button type="submit" class="btn-danger">{{ $t('undo') }}</button></form></details>
                        @endif
                    </div>
                @endforeach
            </section>
        @endif
        <section class="card">
            <h2 class="font-semibold">{{ $t('monthly') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ $t('monthly_help') }}</p>
            @if (! $row->isChecked())
                <p class="mt-2 text-sm text-amber-800">{{ $t('monthly_check') }}</p>
            @else
                @if ($live)<p class="mt-2 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-900">@if ($term->state === 'offered'){{ $t('monthly_offered') }}: @endif{{ $t('monthly_now', ['limit' => Money::show($term->limit_paisa), 'day' => Display::number($term->pay_day), 'standing' => Money::show($standing)]) }}</p>@endif
                @allowed('commerce.service.plan.manage')
                    @if ($row->isActive())
                        <form method="POST" action="{{ route('panel.service_offices.monthly', $row) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>
                            @csrf
                            <x-form.number name="limit" :label="$f('limit')" :value="$live ? $taka($term->limit_paisa) : null" required class="h-12" />
                            <x-form.number name="pay_day" :label="$f('pay_day')" :value="$live ? $term->pay_day : null" required class="h-12" />
                            <button type="submit" class="btn-primary h-12 sm:col-span-2 sm:w-fit">{{ $t('monthly_save') }}</button>
                        </form>
                    @endif
                    @if ($live)<form method="POST" action="{{ route('panel.service_offices.monthly_stop', $row) }}" class="mt-3">@csrf<button type="submit" class="btn-secondary">{{ $t('monthly_stop') }}</button></form>@endif
                @endallowed
            @endif
        </section>
    </div>
</x-layouts.panel>
