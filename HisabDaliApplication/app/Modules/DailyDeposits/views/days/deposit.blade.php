{{-- M38.02 One deposit: what, when, by whom, the receipt, the SMS, and taking it back (/panel/daily_deposits/{deposit}). Needs $deposit, $label, $after, $papers, $blocked, $reason. Added by hand (batch 21). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $driver = $deposit->dailyDay?->driver_id; @endphp
<x-layouts.panel :title="__('daily_deposits.deposit')">
    <a href="{{ route('panel.daily_deposits.index', ['day' => $deposit->day->toDateString()]) }}" class="btn-link !px-0">← {{ __('daily_deposits.title') }}, {{ Display::date($deposit->day) }}</a>
    <div class="mt-1 flex flex-wrap items-center gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ $deposit->party?->name }}: {{ Money::show($deposit->amount_paisa) }}</h1>@if (! $deposit->counts())<span class="rounded-full bg-rose-100 px-2 py-0.5 text-sm text-rose-800">{{ __('daily_deposits.reversed') }}</span>@endif</div>

    <dl class="card my-4 grid max-w-3xl gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
        <div><dt class="text-gray-500">{{ __('daily_deposits.receipt.number') }}</dt><dd>@if (Access::allows('transport.collection.deposit.view'))<a href="{{ route('panel.vouchers.show', $deposit->voucher_id) }}" class="btn-link !px-0">{{ $deposit->voucher?->number }}</a>@endif</dd></div>
        <div><dt class="text-gray-500">{{ __('daily_deposits.fields.day') }}</dt><dd>{{ Display::date($deposit->day) }}@if ($deposit->late_days > 0) @include('daily_deposits::partials.late', ['days' => $deposit->late_days, 'at' => $deposit->created_at, 'name' => $deposit->creator?->name, 'reason' => $deposit->late_reason])@elseif ($deposit->writtenLater()) <span class="text-gray-500">{{ __('daily_deposits.written_on', ['day' => Display::date($deposit->created_at->copy()->timezone('Asia/Dhaka'))]) }}</span>@endif</dd></div>
        @if ($label !== '')<div><dt class="text-gray-500">{{ __('daily_deposits.fields.vehicle') }}</dt><dd>{{ $label }}@if ($deposit->dailyDay && $deposit->dailyDay->shift !== 'full') · {{ __('daily_deposits.shifts.'.$deposit->dailyDay->shift) }}@endif</dd></div>@endif
        <div><dt class="text-gray-500">{{ __('daily_deposits.fields.account_id') }}</dt><dd>{{ $deposit->account?->label() }}</dd></div>
        <div><dt class="text-gray-500">{{ __('daily_deposits.fields.written_by') }}</dt><dd>{{ $deposit->creator?->name ?? '—' }}, {{ Display::digits($deposit->created_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}</dd></div>
        <div><dt class="text-gray-500">{{ __('daily_deposits.after') }}</dt><dd>@include('daily_deposits::partials.owed', ['paisa' => $after])</dd></div>
        @if ($deposit->sms_state)<div><dt class="text-gray-500">SMS</dt><dd>{{ __('daily_deposits.sms_states.'.$deposit->sms_state) }}@if ($deposit->sms_reason && \Illuminate\Support\Facades\Lang::has('daily_deposits.sms_reasons.'.$deposit->sms_reason)) ({{ __('daily_deposits.sms_reasons.'.$deposit->sms_reason) }})@endif</dd></div>@endif
        @if (! $deposit->counts())<div class="sm:col-span-2"><dt class="text-gray-500">{{ __('daily_deposits.fields.reason') }}</dt><dd>{{ $deposit->voucher?->reversal_reason }} ({{ $deposit->voucher?->reverser?->name }})</dd></div>@endif
    </dl>

    <p class="mb-4 flex flex-wrap gap-2">
        @foreach ($papers as $paper)<a href="{{ route('panel.daily_deposits.receipt', [$deposit, 'paper' => $paper]) }}" class="{{ $loop->first ? 'btn-primary' : 'btn-secondary' }}" target="_blank" rel="noopener">{{ __('daily_deposits.receipt.print') }}: {{ __('daily_deposits.papers.'.$paper) }}</a>@endforeach
        @if ($driver)<a href="{{ route('panel.daily_deposits.driver', [$driver, 'month' => $deposit->day->format('Y-m')]) }}" class="btn-secondary">{{ __('daily_deposits.driver_book') }}</a>@endif
    </p>

    @if ($deposit->counts() && Access::allows('transport.collection.deposit.reverse'))
        <section class="card max-w-3xl" aria-labelledby="reverse-title">
            <h2 id="reverse-title" class="font-semibold">{{ __('daily_deposits.reverse') }}</h2>
            @if ($blocked)<p class="mt-1 text-sm text-gray-600">{{ $blocked }}</p>
            @else
                <p class="mb-3 mt-1 text-sm text-gray-600">{{ __('daily_deposits.reverse_help') }}</p>
                <form method="POST" action="{{ route('panel.daily_deposits.reverse', $deposit) }}" class="space-y-3" novalidate>
                    @csrf
                    <x-form.text name="reason" :label="__('daily_deposits.fields.reason')" maxlength="{{ $reason[1] }}" required />
                    @error('deposit')<p class="error">{{ $message }}</p>@enderror
                    <button type="submit" class="btn-danger">{{ __('daily_deposits.reverse') }}</button>
                </form>
            @endif
        </section>
    @endif
</x-layouts.panel>
