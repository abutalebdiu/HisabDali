{{-- M44.03 One booking (/panel/travel_bookings/{booking}). Needs what BookingController::show gives. Added by hand (batch 27). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\TravelBookings\Support\BookingText; use App\Modules\TravelBookings\Support\BookingWords; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display;
    $may = Access::allows('service.travel.booking.manage'); $take = Access::allows('service.travel.money.receive'); $manage = Access::allows('service.travel.money.manage');
    $cancelled = $booking->state === 'cancelled'; $waits = $booking->state === 'waiting'; $business = CurrentBusiness::get();
    $wrong = fn (string $form) => collect($errors->keys())->contains(fn (string $k) => str_starts_with($k, $form.'_'));
@endphp
<x-layouts.panel :title="Display::digits($booking->number())">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-sm"><a href="{{ route('panel.travel_bookings.index') }}" class="hover:underline">{{ __('travel_bookings.title') }}</a></p>
            <h1 class="text-xl font-semibold sm:text-2xl">{{ $booking->party?->name }}</h1>
            <p class="text-sm text-gray-700"><a href="{{ route('panel.travel_bookings.index', ['group' => $booking->group_id]) }}" class="hover:underline">{{ $booking->group->label() }}</a></p>
            <p class="text-sm text-gray-600">{{ Display::digits($booking->number()) }} · {{ $booking->stateLabel() }}@if ($booking->isOpen() && ! $waits) · {{ BookingWords::state($money) }}@endif</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($mobile)<a href="tel:{{ $mobile }}" class="btn-secondary">{{ __('travel_bookings.buttons.call') }}</a>@endif
            <a href="{{ route('panel.travel_bookings.form', $booking) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('travel_bookings.buttons.form') }}</a>
            @if ($may && $booking->isOpen())<a href="{{ route('panel.travel_bookings.edit', $booking) }}" class="btn-secondary">{{ __('travel_bookings.buttons.edit') }}</a>@endif
        </div>
    </div>
    @error('booking')<p class="alert-error" role="alert">{{ $message }}</p>@enderror

    @if ($waits)
        <section id="seat" class="card mb-4 !border-amber-300" aria-labelledby="seat-title">
            <h2 id="seat-title" class="font-semibold">{{ __('travel_bookings.parts.waits') }}</h2>
            <p class="text-sm">{{ __('travel_bookings.waits_text', ['need' => Display::number($booking->lines->where('takes_seat', true)->count()), 'left' => Display::number($seats['left'])]) }}</p>
            @if ($next && ! $next->is($booking))<p class="mt-1 text-sm">{{ __('travel_bookings.before_you') }} <a href="{{ route('panel.travel_bookings.show', $next) }}" class="btn-link">{{ $next->party?->name }}</a></p>@endif
            @if ($may && $booking->lines->where('takes_seat', true)->count() <= $seats['left'] && $booking->group->state === 'active')
                <form method="POST" action="{{ route('panel.travel_bookings.seat', $booking) }}" class="mt-2">@csrf
                    @if ($next && ! $next->is($booking))<x-form.checkbox name="seat_over" :label="__('travel_bookings.boxes.over')" />@endif
                    <button type="submit" class="btn-primary mt-2">{{ __('travel_bookings.buttons.seat') }}</button></form>
            @endif
            @if (! ($next && ! $next->is($booking)))@error('seat_over')<p class="error" role="alert">{{ $message }}</p>@enderror @endif
        </section>
    @endif
    @if ($cancelled)<p class="card mb-4 text-sm">{{ __('travel_bookings.cancelled_why', ['date' => $booking->cancelled_at ? Display::date($booking->cancelled_at->setTimezone('Asia/Dhaka')) : '', 'reason' => $booking->cancel_reason]) }}</p>@endif
    @if ($tooLate && ! $cancelled)<p class="card mb-4 !border-amber-300 text-sm">{{ __('travel_bookings.too_late', ['date' => Display::date($booking->group->departs_on)]) }}</p>@endif

    @include('travel_reminders::partials.consent')
    <div class="grid gap-4 lg:grid-cols-2">
        <div class="space-y-4">
            <section class="card" aria-labelledby="money-title">
                <h2 id="money-title" class="mb-2 font-semibold">{{ __('travel_bookings.parts.money') }}</h2>
                <dl class="grid grid-cols-[1fr_auto] gap-y-1 text-sm">
                    @if (! $cancelled)
                        @if ($booking->discount_paisa > 0)
                            <dt>{{ __('travel_bookings.money.goods') }}</dt><dd class="text-right">{{ Money::show($booking->goods_paisa) }}</dd>
                            <dt>{{ __('travel_bookings.money.discount') }}</dt><dd class="text-right">− {{ Money::show($booking->discount_paisa) }}</dd>
                        @endif
                        <dt class="font-semibold">{{ __('travel_bookings.money.total') }}</dt><dd class="text-right font-semibold">{{ Money::show($money['total']) }}</dd>
                        <dt>{{ __('travel_bookings.money.paid') }}</dt><dd class="text-right">{{ Money::show($money['paid']) }}</dd>
                        <dt class="text-base font-semibold">{{ __('travel_bookings.money.left') }}</dt><dd class="text-right text-base font-semibold">{{ Money::show($money['left']) }}</dd>
                    @endif
                    @if ($money['over'] > 0)<dt class="font-semibold text-rose-700">{{ __('travel_bookings.money.over') }}</dt><dd class="text-right font-semibold text-rose-700">{{ Money::show($money['over']) }}</dd>@endif
                </dl>
                @if ($booking->state === 'completed')<p class="mt-2 text-xs text-gray-600">{{ __($booking->isIncome() ? 'travel_bookings.is_income' : 'travel_bookings.is_not_income') }}</p>@if ($money['party_owed'] !== null && $money['party_owed'] < $money['owed'])<p class="text-xs text-gray-600">{{ __('travel_bookings.paid_elsewhere') }}</p>@endif @endif
                @if ($vat)<p class="mt-2 text-xs text-amber-800">{{ __('travel_bookings.no_vat') }}</p>@endif
            </section>

            @if ($take && ! $cancelled && ! $waits && $money['left'] > 0)
                @include('travel_bookings::partials.money_form', ['amount' => $money['next'] ? min($money['left'], $money['next']['left']) : $money['left'], 'open' => $money['state'] === 'late' || $money['paid'] === 0])
            @endif

            @if ($money['over'] > 0 && $manage)
                <details id="back" class="card" @if ($cancelled || $wrong('back')) open @endif>
                    <summary class="cursor-pointer font-semibold">{{ __('travel_bookings.forms.back') }}</summary>
                    <p class="mt-1 text-sm text-gray-600">{{ __($cancelled ? 'travel_bookings.help.back_cancelled' : 'travel_bookings.help.back', ['amount' => Money::show($money['over'])]) }}</p>
                    <form method="POST" action="{{ route('panel.travel_bookings.back', $booking) }}" class="mt-3 space-y-3" novalidate>
                        @csrf <input type="hidden" name="back_key" value="{{ old('back_key', (string) Str::uuid()) }}">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <x-form.number name="back_back" :label="__('travel_bookings.boxes.back')" />
                            <x-form.select name="back_account" :label="__('travel_bookings.boxes.account_out')" :options="$accounts" :value="array_key_first($accounts)" />
                            <x-form.date name="back_day" :label="__('travel_bookings.boxes.day')" :value="$today" required />
                            @if ($cancelled)<x-form.number name="back_keep" :label="__('travel_bookings.boxes.keep')" :help="__('travel_bookings.help.keep')" />@endif
                            <x-form.text name="back_reason" :label="__('travel_bookings.boxes.reason')" maxlength="150" :help="$cancelled ? __('travel_bookings.help.keep_reason') : null" />
                        </div>
                        @foreach (['back_booking', 'back_key'] as $field) @error($field)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
                        <button type="submit" class="btn-primary">{{ __('travel_bookings.buttons.back') }}</button>
                    </form>
                </details>
            @endif

            @if ($money['rows'] !== [])
                <section id="dues" class="card" aria-labelledby="dues-title">
                    <div class="flex items-start justify-between gap-3"><h2 id="dues-title" class="font-semibold">{{ __('travel_bookings.parts.dues') }}</h2>@if ($may)<a href="{{ route('panel.travel_bookings.dues', $booking) }}" class="btn-link">{{ __('travel_bookings.buttons.dues') }}</a>@endif</div>
                    <ul class="mt-1 divide-y divide-gray-100 text-sm">
                        @foreach ($money['rows'] as $row)
                            <li class="flex items-start justify-between gap-3 py-2">
                                <span><span class="block">{{ Display::number($row['no']) }}. {{ BookingWords::day($row['due_on']) }}</span>@if (! $waits)<span @class(['block text-xs', 'text-rose-700' => $row['state'] === 'late', 'text-emerald-700' => $row['state'] === 'paid', 'text-gray-600' => ! in_array($row['state'], ['late', 'paid'], true)])>{{ __('travel_bookings.due_states.'.$row['state']) }}</span>@endif</span>
                                <span class="text-right"><span class="block font-medium">{{ Money::show($row['paisa']) }}</span>@if ($row['paid'] > 0 && $row['left'] > 0)<span class="block text-xs text-gray-600">{{ __('travel_bookings.part_left', ['amount' => Money::show($row['left'])]) }}</span>@endif</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        <div class="space-y-4">
            <section id="who" class="card" aria-labelledby="who-title">
                <h2 id="who-title" class="font-semibold">{{ __('travel_bookings.parts.who') }} ({{ Display::number($booking->lines->count()) }})</h2>
                @error('who')<p class="error" role="alert">{{ $message }}</p>@enderror
                @php $edit = $may && $names && ! $cancelled; @endphp
                @if ($edit)<form method="POST" action="{{ route('panel.travel_bookings.who', $booking) }}" novalidate>@csrf @endif
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($booking->lines as $i => $one)
                        @php $id = (string) $one->getKey(); @endphp
                        <li class="py-2">
                            <div class="flex items-start justify-between gap-3">
                                <span class="min-w-0"><span class="block font-medium">{{ $names && $one->who() ? $one->who() : __('travel_bookings.person', ['n' => Display::number($i + 1)]) }}</span><span class="block text-xs text-gray-600">{{ $one->priceLabel() }}</span></span>
                                <span class="shrink-0">{{ Money::show($one->price_paisa) }}</span>
                            </div>
                            @foreach ($papers[$id] ?? [] as $paper)<p class="text-xs text-amber-800">{{ $paper['text'] }}</p>@endforeach
                            @if ($edit)
                                <details class="mt-1" @if ($errors->has('who.'.$id.'.*')) open @endif><summary class="cursor-pointer text-xs text-emerald-800">{{ __($one->who() ? 'travel_bookings.buttons.rename' : 'travel_bookings.buttons.name') }}</summary>
                                    <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                        <x-form.select :name="'who['.$id.'][traveller_id]'" :label="__('travel_bookings.fields.traveller')" :options="$travellers" :value="$one->traveller_id" />
                                        <x-form.text :name="'who['.$id.'][name]'" :label="__('travel_bookings.fields.name_now')" :value="$one->name" maxlength="100" />
                                    </div></details>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($edit)
                    <div class="mt-2 flex flex-wrap items-center gap-2"><button type="submit" class="btn-secondary">{{ __('travel_bookings.buttons.save_names') }}</button>
                        @if (Access::allows('service.travel.traveller.manage') && Route::has('panel.travellers.create'))<a href="{{ route('panel.travellers.create', ['party' => $booking->party_id]) }}" class="btn-link">{{ __('travel_bookings.buttons.new_traveller') }}</a>@endif</div></form>
                @endif
                @if ($out->isNotEmpty())<details class="mt-2 text-sm"><summary class="cursor-pointer text-gray-600">{{ __('travel_bookings.dropped', ['n' => Display::number($out->count())]) }}</summary><ul class="mt-1">@foreach ($out as $one)<li class="flex justify-between gap-3 text-gray-500 line-through"><span>{{ $names && $one->who() ? $one->who() : $one->priceLabel() }}</span><span>{{ Money::show($one->price_paisa) }}</span></li>@endforeach</ul></details>@endif
            </section>

            @if ($booking->note)<section class="card text-sm"><h2 class="font-semibold">{{ __('travel_bookings.fields.note') }}</h2><p class="whitespace-pre-line">{{ $booking->note }}</p></section>@endif

            @if ($vouchers->isNotEmpty())
                <section id="vouchers" class="card" aria-labelledby="vouchers-title">
                    <h2 id="vouchers-title" class="font-semibold">{{ __('travel_bookings.parts.vouchers') }}</h2>
                    @error('reverse_why')<p class="error" role="alert">{{ $message }}</p>@enderror
                    @if ($manage && $blocked)<p class="text-xs text-gray-600">{{ $blocked }}</p>@endif
                    <ul class="mt-1 divide-y divide-gray-100 text-sm">
                        @foreach ($vouchers as $voucher)
                            @php $cash = $voucher->lines->firstWhere('line_kind', 'payment'); $live = $voucher->isPosted(); $kept = $voucher->voucher_type === 'travel_refund' ? $voucher->total_paisa - $voucher->paid_paisa : 0; @endphp
                            <li class="py-2">
                                <div class="flex items-start justify-between gap-3">
                                    <div @class(['min-w-0', 'text-gray-500 line-through' => ! $live])><a href="{{ route('panel.vouchers.show', $voucher) }}" class="hover:underline">{{ __('vouchers.types.'.$voucher->voucher_type) }}</a><span class="block text-xs text-gray-600">{{ Display::date($voucher->voucher_date) }} · {{ Display::digits((string) $voucher->number) }}@if ($cash) · {{ $cash->account?->label() }}@endif</span></div>
                                    <div class="shrink-0 text-right"><span @class(['font-medium', 'text-gray-500 line-through' => ! $live])>{{ Money::show($voucher->total_paisa) }}</span>@if ($kept > 0)<span class="block text-xs text-gray-600">{{ __('travel_bookings.of_it_kept', ['amount' => Money::show($kept)]) }}</span>@endif</div>
                                </div>
                                @if (! $live)<p class="text-xs text-gray-600">{{ __('travel_bookings.reversed_why', ['reason' => $voucher->reversal_reason]) }}</p>
                                @else
                                    @if ($voucher->voucher_type === 'travel_receipt')
                                        <a href="{{ route('panel.travel_bookings.receipt', [$booking, $voucher]) }}" class="btn-link !px-0" target="_blank" rel="noopener">{{ __('travel_bookings.buttons.receipt') }}</a>
                                        <details class="mt-1"><summary class="cursor-pointer text-xs text-gray-600">{{ __('travel_bookings.buttons.receipt_text') }}</summary><textarea readonly rows="4" class="input mt-1 text-xs" aria-label="{{ __('travel_bookings.buttons.receipt_text') }}">{{ BookingText::receipt($business, $booking, $voucher, $money) }}</textarea></details>
                                    @endif
                                    @if ($manage && ! $blocked)
                                        <details class="mt-1"><summary class="cursor-pointer text-xs text-rose-700">{{ __('travel_bookings.buttons.reverse') }}</summary>
                                            <form method="POST" action="{{ route('panel.travel_bookings.reverse', [$booking, $voucher]) }}" class="mt-1 flex flex-wrap gap-2" novalidate>@csrf
                                                <input type="text" name="reverse_why" class="input min-w-0 flex-1" maxlength="250" placeholder="{{ __('travel_bookings.help.why', ['min' => Display::number($reason[0])]) }}" aria-label="{{ __('travel_bookings.boxes.why') }}" required><button type="submit" class="btn-secondary">{{ __('travel_bookings.buttons.reverse') }}</button></form></details>
                                    @endif
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="card" aria-labelledby="text-title">
                <h2 id="text-title" class="font-semibold">{{ __('travel_bookings.parts.text') }}</h2>
                <p class="text-sm text-gray-600">{{ __('travel_bookings.help.text') }}</p>
                <textarea readonly rows="7" class="input mt-2 text-sm" aria-labelledby="text-title">{{ $text }}</textarea>
            </section>

            @if ($booking->isOpen())
                @allowed('service.travel.booking.cancel')
                    <details id="cancel" class="card" @if ($wrong('cancel')) open @endif>
                        <summary class="cursor-pointer font-semibold text-rose-700">{{ __('travel_bookings.forms.cancel') }}</summary>
                        <p class="mt-1 text-sm text-gray-600">{{ __($money['held'] > 0 ? 'travel_bookings.help.cancel_held' : 'travel_bookings.help.cancel', ['amount' => Money::show($money['held'])]) }}</p>
                        <form method="POST" action="{{ route('panel.travel_bookings.cancel', $booking) }}" class="mt-3 space-y-3" novalidate>@csrf
                            <x-form.text name="cancel_why" :label="__('travel_bookings.boxes.why')" maxlength="250" required />
                            <button type="submit" class="btn-secondary !text-rose-700">{{ __('travel_bookings.buttons.cancel') }}</button></form>
                    </details>
                @endallowed
            @endif
        </div>
    </div>
</x-layouts.panel>
