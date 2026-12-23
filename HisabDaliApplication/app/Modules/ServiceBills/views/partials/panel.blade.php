{{-- M81.09, M81.08 The bill on the provider's page of a booking: money taken with a few big buttons, taken back, let off. Needs $booking. Draws nothing without a bill of the open business. Added by hand (batch 23). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBills\Models\ServiceBill; use App\Modules\ServiceBills\Support\BillFigures; use App\Modules\ServiceBills\Support\Bills; use App\Modules\ServiceBookings\Support\BookingWords as W;
    use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display; use Illuminate\Support\Str;
    $bill = in_array($booking->state, ['done', 'cancelled'], true) ? ServiceBill::query()->where('service_booking_id', $booking->getKey())->where('business_id', CurrentBusiness::id())->with(['lines', 'payments'])->orderByDesc('issued_at')->first()?->setRelation('booking', $booking) : null;
@endphp
@if ($bill)
    <section class="card" id="bill">
        <div class="flex flex-wrap items-center gap-3"><h2 class="font-semibold">{{ __('service_bill.title.'.$bill->kind) }}</h2> @include('service_bills::partials.state')</div>
        <p class="mt-1 text-xs text-gray-500">{{ Display::digits($bill->number) }} · {{ W::time($bill->issued_at) }}</p>
        @if ($bill->total_paisa === 0)
            <p class="mt-3 text-sm text-gray-700">{{ __('service_bill.nothing') }}</p>
        @else
            <div class="mt-3">@include('service_bills::partials.lines', ['lines' => $bill->lines, 'total' => $bill->total_paisa])</div>
            @include('service_bills::partials.sums')
            @if (BillFigures::ours($bill) > 0 && Access::allows('commerce.service.money.view'))
                <p class="mt-2 text-xs text-gray-600">{{ __('service_bill.panel.ours', ['amount' => Money::show(BillFigures::ours($bill))]) }} <a href="{{ route('panel.seller_dues.index') }}" class="underline">{{ __('service_bill.panel.to_dues') }}</a></p>
            @endif
            @includeIf('service_bills::partials.online_money')

            @if ($bill->isOpen())
                @allowed('commerce.service.bill.take')
                    <form method="POST" action="{{ route('panel.service_bills.take', $booking->number) }}" class="mt-4 space-y-3 rounded-xl bg-gray-50 p-4" novalidate>
                        @csrf
                        <input type="hidden" name="form_key" value="{{ old('form_key', (string) Str::uuid()) }}">
                        <h3 class="font-medium">{{ __('service_bill.panel.take') }}</h3>
                        <x-form.number name="amount" :label="__('service_bill.fields.amount')" :value="preg_replace('/\.00$/', '', Money::toTaka($bill->left()))" required :help="__('service_bill.panel.take_help', ['left' => Money::show($bill->left())])" class="h-12 text-lg" />
                        <fieldset>
                            <legend class="label">{{ __('service_bill.fields.method') }}</legend>
                            <div class="grid grid-cols-3 gap-2">
                                @foreach (Bills::METHODS as $way)
                                    <label class="flex h-12 cursor-pointer items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-2 text-sm font-medium has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="radio" name="method" value="{{ $way }}" @checked(old('method', $booking->payment) === $way)> {{ __('service_bill.methods.'.$way) }}</label>
                                @endforeach
                            </div>
                            @error('method')<p class="error">{{ $message }}</p>@enderror
                        </fieldset>
                        <x-form.text name="reference" :label="__('service_bill.fields.reference')" maxlength="60" :help="__('service_bill.panel.reference_help')" />
                        <button type="submit" class="btn-primary h-12 w-full text-base sm:w-auto">{{ __('service_bill.panel.take_button') }}</button>
                    </form>
                @endallowed
                @allowed('commerce.service.bill.let_off')
                    <details class="mt-3" @if ($errors->hasAny(['off_amount', 'off_why', 'let_off'])) open @endif>
                        <summary class="cursor-pointer text-sm font-medium">{{ __('service_bill.panel.let_off') }}</summary>
                        <form method="POST" action="{{ route('panel.service_bills.let_off', $booking->number) }}" class="mt-3 max-w-sm space-y-3" novalidate>
                            @csrf
                            <input type="hidden" name="off_left" value="{{ $bill->left() }}">
                            <p class="text-sm text-gray-600">{{ __('service_bill.panel.let_off_note') }}@if (BillFigures::ours($bill) > 0) {{ __('service_bill.panel.let_off_ours') }}@endif</p>
                            <x-form.number name="off_amount" :label="__('service_bill.fields.off_amount')" :value="preg_replace('/\.00$/', '', Money::toTaka($bill->left()))" required />
                            <x-form.text name="off_why" :label="__('service_bill.fields.off_why')" required maxlength="250" />
                            <button type="submit" class="btn-secondary">{{ __('service_bill.panel.let_off_sure') }}</button>
                        </form>
                    </details>
                @endallowed
            @endif
            @include('service_bills::partials.payments', ['undo' => Access::allows('commerce.service.bill.take')])
            @if ($bill->let_off_why)<p class="mt-2 text-xs text-gray-600">{{ __('service_bill.panel.let_off_because', ['why' => $bill->let_off_why, 'time' => W::time($bill->let_off_at)]) }}</p>@endif
            <p class="mt-4"><a href="{{ route('panel.service_bills.show', $booking->number) }}" class="btn-secondary">{{ __('service_bill.paper') }}</a></p>
        @endif
    </section>
@endif
