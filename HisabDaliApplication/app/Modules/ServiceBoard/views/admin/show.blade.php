{{--
    M81.15 One booking for HisabDali (/admin/service_board/{number}). Needs $booking (asks, steps, quotes, bills, item.category, business.owner),
    $revealed (address and numbers, for one view after a reason), $providers (by id), $moves, $complaints, $sms, $notes and $may (cancel, open, prolong).
    Added by hand (batch 23).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBoard\Models\BoardNote; use App\Modules\ServiceBoard\Support\BoardRules; use App\Modules\ServiceBoard\Support\BoardWords; use App\Modules\ServiceBookings\Support\BookingWords as W;
    use App\Support\Access\Access; use App\Support\Display;
    $t = fn (string $key, array $fill = []) => __('service_board.'.$key, $fill);
    [$least, $most] = (array) BoardRules::get('words');
    $local = fn (?string $mobile) => str_starts_with((string) $mobile, '+88') ? substr((string) $mobile, 3) : (string) $mobile;
    $button = '!bg-indigo-600 hover:!bg-indigo-700';
    $sees = Access::allows('admin.service_provider.view');
    $post = fn (string $do) => route('admin.service_board.'.$do, $booking->number);
@endphp
<x-layouts.admin :title="$booking->number">
    <a href="{{ route('admin.service_board.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ $t('title') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold sm:text-2xl"><span class="font-mono">{{ $booking->number }}</span> <span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-700">{{ __('service_booking.states.'.$booking->state) }}</span></h1>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <section class="card">
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[10rem_1fr]">
                    <dt class="text-gray-500">{{ $t('columns.what') }}</dt><dd class="font-medium">{{ W::what($booking) }} × {{ Display::number($booking->quantity) }}<span class="block text-xs font-normal text-gray-500">{{ $booking->item?->category?->label() }}</span></dd>
                    <dt class="text-gray-500">{{ $t('columns.when') }}</dt><dd class="font-medium">{{ W::when($booking->day, $booking->slot) }}</dd>
                    <dt class="text-gray-500">{{ $t('show_page.place') }}</dt><dd class="break-words">@if ($revealed && $booking->address !== '')<span class="font-medium">{{ Display::digits($booking->address) }}</span>, @endif{{ W::place($booking->district, $booking->upazila) }}</dd>
                    <dt class="text-gray-500">{{ $t('columns.buyer') }}</dt><dd>{{ $booking->buyer_name }}, {{ Display::digits($revealed ? $local($booking->buyer_mobile) : $booking->maskedMobile()) }}</dd>
                    <dt class="text-gray-500">{{ $t('columns.provider') }}</dt><dd>{{ $booking->provider_name }}@if ($revealed && $booking->business?->owner), {{ Display::digits($booking->business->owner->localMobile()) }}@endif</dd>
                    <dt class="text-gray-500">{{ $t('show_page.price') }}</dt><dd>{{ $booking->parent_id !== null || $booking->service_contract_id !== null ? __($booking->parent_id !== null ? 'service_warranty.free' : 'service_contracts.job.price') : W::price($booking->price_type, $booking->quantity, $booking->unit_paisa, $booking->visit_paisa, $booking->estimate_paisa) }}</dd>
                    <dt class="text-gray-500">{{ $t('show_page.problem') }}</dt><dd class="whitespace-pre-line break-words">{{ blank($booking->problem) ? '—' : ($revealed ? $booking->problem : W::covered($booking->problem)) }}</dd>
                    @if ($booking->photos_count > 0)<dt class="text-gray-500">{{ $t('show_page.photos') }}</dt><dd>{{ Display::number($booking->photos_count) }}</dd>@endif
                    @if ($booking->answer_by && $booking->state === $booking::REQUESTED)<dt class="text-gray-500">{{ $t('show_page.answer_by') }}</dt><dd>{{ W::time($booking->answer_by) }} ({{ BoardWords::waits($booking->answer_by) }})</dd>@endif
                    @if ($booking->state === $booking::PICK)<dt class="text-gray-500">{{ $t('show_page.pick_until') }}</dt><dd>{{ W::time($booking->pickUntil()) }}</dd>@endif
                </dl>
            </section>

            <section class="card overflow-x-auto">
                <h2 class="mb-2 font-semibold">{{ $t('show_page.asked') }}</h2>
                <table class="table">
                    <thead><tr><th>{{ $t('columns.provider') }}</th><th>{{ $t('columns.when') }}</th><th>{{ $t('show_page.result') }}</th><th>{{ $t('show_page.took') }}</th></tr></thead>
                    <tbody>
                        @foreach ($booking->asks as $ask)
                            @php $p = $providers->get((string) $ask->service_provider_id); @endphp
                            <tr>
                                <td>@if ($p && $sees)<a href="{{ route('admin.service_providers.show', $p) }}" class="text-indigo-700 hover:underline">{{ $ask->provider_name }}</a>@else{{ $ask->provider_name }}@endif @if ($p)<a href="{{ route('admin.service_board.index', ['status' => 'all', 'provider' => $p->number]) }}" class="block text-xs text-gray-500 hover:underline">{{ $t('show_page.all_of') }}</a>@endif</td>
                                <td class="whitespace-nowrap">{{ W::when($ask->day, $ask->slot) }}</td>
                                <td>{{ $t('results.'.$ask->result) }}@if ($ask->reason && Lang::has('service_booking.reasons.'.$ask->reason))<span class="block text-xs text-gray-500">{{ __('service_booking.reasons.'.$ask->reason) }}</span>@endif</td>
                                <td class="whitespace-nowrap">{{ $ask->answered_at ? BoardWords::span($ask->asked_at, $ask->answered_at) : '—' }}<span class="block text-xs text-gray-500">{{ W::time($ask->asked_at) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            @foreach ($booking->quotes as $quote)
                <section class="card overflow-x-auto text-sm">
                    <h2 class="mb-2 flex flex-wrap items-center gap-2 font-semibold">{{ $t('show_page.quote', ['no' => Display::number($quote->no)]) }} <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-normal">{{ $t('quote_states.'.$quote->state) }}</span></h2>
                    <table class="table"><tbody>
                        @foreach ($quote->lines as $line)<tr><td>{{ $line->name }}</td><td class="whitespace-nowrap">{{ $t('line_kinds.'.$line->kind) }}</td><td class="whitespace-nowrap text-right">{{ Money::show($line->amount_paisa) }}</td></tr>@endforeach
                        <tr class="font-semibold"><td colspan="2">{{ $t('show_page.total') }}</td><td class="whitespace-nowrap text-right">{{ Money::show($quote->total_paisa) }}</td></tr>
                    </tbody></table>
                    <p class="mt-2 text-xs text-gray-500">{{ $t('show_page.sent_at', ['time' => W::time($quote->sent_at)]) }}@if ($quote->answered_at) · {{ $t('show_page.answered_at', ['time' => W::time($quote->answered_at)]) }}@endif</p>
                </section>
            @endforeach

            @foreach ($booking->bills as $bill)
                <section class="card overflow-x-auto text-sm">
                    <h2 class="mb-2 flex flex-wrap items-center gap-2 font-semibold">{{ $t('bill_kinds.'.$bill->kind) }} <span class="font-mono">{{ $bill->number }}</span> <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-normal">{{ $t('bill_states.'.$bill->state) }}</span></h2>
                    <table class="table"><tbody>
                        @foreach ($bill->lines as $line)<tr><td>{{ $line->label() }}</td><td class="whitespace-nowrap text-right">{{ Money::show($line->amount_paisa) }}</td></tr>@endforeach
                        <tr class="font-semibold"><td>{{ $t('show_page.total') }}</td><td class="whitespace-nowrap text-right">{{ Money::show($bill->total_paisa) }}</td></tr>
                        @if ($bill->let_off_paisa > 0)<tr><td>{{ $t('show_page.let_off') }}</td><td class="whitespace-nowrap text-right">{{ Money::show($bill->let_off_paisa) }}</td></tr>@endif
                        <tr class="font-semibold"><td>{{ $t('show_page.left') }}</td><td class="whitespace-nowrap text-right">{{ Money::show($bill->left()) }}</td></tr>
                    </tbody></table>
                    @if ($bill->payments->isNotEmpty())
                        <ul class="mt-2 space-y-1">@foreach ($bill->payments as $payment)<li @class(['line-through text-gray-400' => $payment->undone_at])>{{ $t('methods.'.$payment->method) }} {{ Money::show($payment->amount_paisa) }}, {{ W::time($payment->taken_at) }}</li>@endforeach</ul>
                    @endif
                    <p class="mt-2 text-xs text-gray-500">{{ $t('show_page.for_us', ['commission' => Money::show($bill->commission_paisa + $bill->vat_paisa), 'fees' => Money::show($bill->service_fee_paisa + $bill->job_fee_paisa)]) }}</p>
                </section>
            @endforeach

            @if ($moves->isNotEmpty())
                <section class="card text-sm">
                    <h2 class="mb-2 font-semibold">{{ $t('show_page.moves') }}</h2>
                    <ul class="space-y-1">@foreach ($moves as $move)<li>{{ $t('move_sides.'.$move->side) }}: {{ W::when($move->from_day, $move->from_slot) }} → {{ W::when($move->to_day, $move->to_slot) }} <span class="text-gray-500">({{ $t('move_states.'.$move->state) }})</span></li>@endforeach</ul>
                </section>
            @endif

            <section class="card text-sm">
                <h2 class="mb-2 font-semibold">{{ $t('show_page.steps') }}</h2>
                <ol class="space-y-2">@foreach ($booking->steps as $step)<li class="flex flex-wrap justify-between gap-2 border-l-2 border-indigo-400 pl-3"><span>{{ __('service_booking.actions.'.$step->action, ['who' => $step->note ?? __('service_booking.fields.provider')]) }}</span><span class="text-xs text-gray-500">{{ W::time($step->created_at) }}</span></li>@endforeach</ol>
            </section>

            @if ($sms->isNotEmpty())
                <section class="card overflow-x-auto text-sm">
                    <h2 class="mb-2 font-semibold">{{ $t('show_page.sms') }}</h2>
                    <table class="table"><tbody>@foreach ($sms as $row)<tr><td>{{ $t('sms_events.'.$row->event) }}</td><td>{{ $t('sms_states.'.$row->status) }}</td><td class="whitespace-nowrap text-right text-xs text-gray-500">{{ W::time($row->sent_at ?? $row->created_at) }}</td></tr>@endforeach</tbody></table>
                </section>
            @endif
        </div>

        <aside class="space-y-4">
            @includeIf('service_warranty::partials.admin_booking')
            @if ($complaints->isNotEmpty())
                <section @class(['card text-sm', 'border-amber-300 bg-amber-50' => $complaints->contains(fn ($c) => $c->isOpen())])>
                    <h2 class="font-semibold">{{ $t('show_page.complaints') }}</h2>
                    <ul class="mt-2 space-y-2">@foreach ($complaints as $row)<li>@if (Access::allows('admin.complaint.view'))<a href="{{ route('admin.complaints.show', $row->number) }}" class="font-mono text-indigo-700 hover:underline">{{ $row->number }}</a>@else<span class="font-mono">{{ $row->number }}</span>@endif {{ $row->kindLabel() }}@if ($row->isBy('seller')) ({{ __('complaint_service.from_provider') }})@endif @include('complaints::partials.state', ['complaint' => $row])</li>@endforeach</ul>
                </section>
            @endif

            @allowed('admin.service_booking.act')
                @unless ($revealed)
                    <details class="card" @if (old('do') === 'look') open @endif>
                        <summary class="cursor-pointer text-sm font-medium">{{ $t('look.title') }}</summary>
                        <form method="POST" action="{{ $post('look') }}" class="mt-3 space-y-3" novalidate>
                            @csrf
                            <input type="hidden" name="do" value="look">
                            <p class="help">{{ $t('look.help') }}</p>
                            <x-form.text name="reason" id="reason_look" :label="$t('fields.reason')" :minlength="$least" :maxlength="$most" required />
                            <button type="submit" class="btn-secondary">{{ $t('look.title') }}</button>
                        </form>
                    </details>
                @endunless
                @foreach (array_keys(array_filter($may)) as $do)
                    <details class="card" @if (old('do') === $do) open @endif>
                        <summary class="cursor-pointer text-sm font-medium">{{ $t('acts.'.$do.'.title') }}</summary>
                        <form method="POST" action="{{ $post($do) }}" class="mt-3 space-y-3" novalidate>
                            @csrf
                            <input type="hidden" name="do" value="{{ $do }}">
                            <p class="help">{{ $t('acts.'.$do.'.help') }}</p>
                            @if ($do === 'prolong')<x-form.select name="minutes" :label="$t('fields.minutes')" :options="collect((array) BoardRules::get('prolong'))->mapWithKeys(fn ($m) => [$m => BoardWords::span(now(), now()->addMinutes($m))])->all()" required />@endif
                            <x-form.textarea name="reason" :id="'reason_'.$do" :label="$t('fields.reason')" :help="$t('reason_help')" :minlength="$least" :maxlength="$most" required />
                            <button type="submit" @class(['btn-danger' => $do === 'cancel', 'btn-primary '.$button => $do !== 'cancel'])>{{ $t('acts.'.$do.'.button') }}</button>
                        </form>
                    </details>
                @endforeach
                <form method="POST" action="{{ $post('note') }}" class="card space-y-3" novalidate>
                    @csrf
                    <input type="hidden" name="do" value="note">
                    <x-form.textarea name="note" :label="$t('fields.note')" :help="$t('note_help')" :minlength="$least" :maxlength="$most" required />
                    <button type="submit" class="btn-secondary">{{ $t('note_add') }}</button>
                </form>
            @endallowed

            @if ($notes->isNotEmpty())
                <section class="card text-sm">
                    <h2 class="font-semibold">{{ $t('show_page.notes') }}</h2>
                    <ol class="mt-2 space-y-3">@foreach ($notes as $note)<li><span class="font-medium">{{ $t('note_kinds.'.$note->kind) }}</span>@if ($note->body !== '')<span class="block whitespace-pre-line break-words">{{ $note->kind === BoardNote::LOOK || $revealed ? $note->body : W::covered($note->body) }}</span>@endif<span class="block text-xs text-gray-500">{{ W::time($note->created_at) }}@if ($note->admin) · {{ $note->admin->name }}@endif</span></li>@endforeach</ol>
                </section>
            @endif
        </aside>
    </div>
</x-layouts.admin>
