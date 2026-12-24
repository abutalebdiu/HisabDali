{{-- M49.03 One request or loan: terms in taka, what to look at before deciding, one form at a time (?do=), instalments and entries. Needs what CoopLoanController::show gives. Added by hand (batch 30). --}}
@php
    use App\Modules\CoopLoans\Support\LoanList; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $day = fn (string $d) => Display::date(CarbonImmutable::parse($d)); $state = LoanList::state($loan, $f); $here = route('panel.coop_loans.show', $loan);
    $big = ['approve' => 'approve.button', 'pay' => 'pay.title', 'take' => 'take.title']; $small = ['close' => 'take.all_title', 'let' => 'let.title', 'undo' => 'undo.title', 'refuse' => 'approve.refuse', 'withdraw' => 'withdraw.title'];
@endphp
<x-layouts.panel :title="$loan->numberLabel()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.coop_loans.index') }}" class="btn-link !px-0">← {{ __('coop_loans.title') }}</a></p>
    @error('coop')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
    @if ($why !== '')<p class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('coop_loans.errors.shut', ['why' => $why]) }} <a href="{{ route('panel.coop_loans.index') }}" class="underline">{{ __('coop_loans.shut.reason_title') }}</a></p>@endif
    <section class="card mb-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $number ? Display::number($number).'. ' : '' }}{{ $loan->party?->name }}</h1>
                <p class="text-sm text-gray-600">{{ $loan->numberLabel() }} · {{ __('coop_loans.show.asked', ['day' => Display::date($loan->asked_on)]) }}@if ($loan->creator), {{ __('coop_loans.show.by', ['name' => $loan->creator->name]) }}@endif</p>
                <p class="mt-1">@include('coop_loans::partials.state')</p></div>
            @if ($f && ! $f['undone'])<div class="text-right"><p class="text-xs text-gray-600">{{ __('coop_loans.show.left') }}</p><p class="text-2xl font-bold tabular-nums">{{ Money::show($f['left']) }}</p>
                @if ($f['late'] > 0)<p class="text-sm text-amber-800">{{ __('coop_loans.show.due') }}: {{ Money::show($f['due']) }}<span class="block text-xs">{{ __('coop_loans.show.late', ['n' => Display::number($f['late_days'])]) }}</span></p>@elseif ($f['next'])<p class="text-sm text-gray-700">{{ __('coop_loans.show.next', ['day' => $day($f['next']['day']), 'sum' => Money::show($f['next']['left'])]) }}</p>@endif</div>@endif
        </div>
        @if ($do === null && $can !== [])
            <div class="mt-4 flex flex-wrap gap-2 print:hidden">@foreach (array_intersect_key($big, array_flip($can)) as $key => $words)<a href="{{ $here }}?do={{ $key }}" class="btn-primary">{{ __('coop_loans.'.$words) }}</a>@endforeach</div>
            <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm print:hidden">@foreach (array_intersect_key($small, array_flip($can)) as $key => $words)<a href="{{ $here }}?do={{ $key }}" class="underline">{{ __('coop_loans.'.$words) }}</a>@endforeach
                @if ($mayEdit)<a href="{{ route('panel.coop_loans.edit', $loan) }}" class="underline">{{ __('coop_loans.show.edit') }}</a>@endif</p>
        @endif
        @if ($loan->status === 'requested' && ! in_array('approve', $can, true) && $why === '')<p class="mt-3 text-sm text-gray-700">{{ $own && $approve ? __('coop_loans.approve.own') : __('coop_loans.approve.no_right') }}</p>@endif
        <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm print:hidden"><a href="{{ route('panel.coop_loans.print', $loan) }}" class="underline">{{ __('coop_loans.show.print') }}</a>@allowed('community.association.member.view')<a href="{{ route('panel.coop_members.show', $loan->party_id) }}" class="underline">{{ __('coop_loans.show.member') }}</a>@endallowed</p>
    </section>

    @if ($do !== null)@include('coop_loans::forms.'.$do)@endif

    <section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('coop_loans.terms.title') }}</h2>
        @include('coop_loans::partials.terms')
        @if ($loan->purpose)<p class="mt-3 text-sm"><span class="text-gray-600">{{ __('coop_loans.fields.purpose') }}:</span> {{ $loan->purpose }}</p>@endif
        <p class="mt-1 text-sm"><span class="text-gray-600">{{ __('coop_loans.show.sureties') }}:</span> {{ $loan->guarantors->isEmpty() ? __('coop_loans.show.no_sureties') : $loan->guarantors->pluck('name')->implode(', ') }}</p>
        @if ($loan->note)<p class="mt-1 text-sm"><span class="text-gray-600">{{ __('coop_loans.fields.note') }}:</span> {{ $loan->note }}</p>@endif
        @if ($loan->decision_words)<p class="mt-3 border-t border-gray-100 pt-3 text-sm"><span class="font-medium">{{ __('coop_loans.approve.title') }}:</span> {{ $loan->decision_words }}<span class="block text-xs text-gray-600">{{ __('coop_loans.show.decided', ['day' => Display::date($loan->decided_on), 'name' => $loan->decider?->name ?? '—']) }}</span></p>@endif
        @if ($loan->loan)<p class="mt-1 text-sm text-gray-700">{{ __('coop_loans.show.given', ['day' => Display::date($loan->loan->started_on)]) }}</p>@endif
    </section>

    @if ($check !== null)
        <section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('coop_loans.check.title') }}</h2>
            <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
                @foreach (['savings', 'shares', 'dues', 'owed'] as $key)<div><dt class="text-gray-600">{{ __('coop_loans.check.'.$key) }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($check[$key]) }}</dd></div>@endforeach
                <div><dt class="text-gray-600">{{ __('coop_loans.check.surety') }}</dt><dd class="font-semibold tabular-nums">{{ Display::number($check['surety']) }}</dd></div></dl>
            @if ($check['over'] !== [])<ul class="mt-3 space-y-1 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">@foreach ($check['over'] as $line)<li>{{ $line }}</li>@endforeach</ul>@endif
            @if (count($check['unset']) === 4)<p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('coop_loans.check.no_limits') }}@allowed('community.association.loan.manage') <a href="{{ route('panel.coop_loans.settings') }}" class="underline">{{ __('coop_loans.check.set') }}</a>@endallowed</p>
            @else @if ($check['over'] === [])<p class="mt-3 text-sm text-emerald-800">{{ __('coop_loans.check.within') }}</p>@endif
                @if ($check['unset'] !== [])<p class="mt-2 text-sm text-amber-900">{{ __('coop_loans.check.some_limits', ['what' => implode(', ', array_map(fn ($k) => __('coop_loans.fields.'.str_replace('_paisa', '', $k)), $check['unset']))]) }}</p>@endif @endif
            <p class="help mt-2">{{ __('coop_loans.help.committee') }}</p>
        </section>
    @endif

    @if ($f && ! $f['undone'])
        <section class="card mb-4 text-sm"><dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach (['left_loan' => $f['loan_left'], 'left_charge' => $f['charge_left'], 'paid' => $f['back'] + $f['charge_got'], 'let' => $f['charge_off'] + $f['loan_off']] as $key => $sum)@if ($key !== 'let' || $sum > 0)<div><dt class="text-gray-600">{{ __('coop_loans.show.'.$key) }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($sum) }}</dd></div>@endif @endforeach</dl></section>
        <section class="card mb-4 !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('coop_loans.show.plan') }}</h2>
            <ol class="mt-2 max-h-96 divide-y divide-gray-100 overflow-y-auto text-sm">@foreach ($f['rows'] as $row)<li class="flex items-start justify-between gap-3 px-4 py-2"><span>{{ Display::number($row['no']) }}. {{ $day($row['day']) }}</span><span class="text-right tabular-nums">{{ Money::show($row['amount']) }}<span @class(['block text-xs', 'text-emerald-800' => $row['state'] === 'paid', 'text-amber-800' => $row['state'] === 'late', 'text-gray-600' => ! in_array($row['state'], ['paid', 'late'], true)])>{{ __('coop_loans.row_state.'.$row['state']) }}@if ($row['paid'] > 0 && $row['left'] > 0) · {{ __('coop_loans.columns.paid') }} {{ Money::show($row['paid']) }}@endif</span></span></li>@endforeach</ol></section>
    @endif
    @if ($loan->loan)
        <section class="card !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('coop_loans.show.entries') }}</h2>
            @if ($entries->isEmpty())<p class="px-4 pb-3 text-sm text-gray-600">{{ __('coop_loans.show.no_entries') }}</p>@endif
            <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($entries as $row)<li class="flex items-start justify-between gap-3 px-4 py-2"><span class="min-w-0">{{ $row->words }}<span class="block text-xs text-gray-600">{{ $day($row->day) }}@if ($row->voucher_id && $row->number !== '')@if (\App\Modules\Vouchers\Support\VoucherAccess::canView($row->type ?? 'loan_given')) · <a href="{{ route('panel.vouchers.show', $row->voucher_id) }}" class="underline">{{ $row->number }}</a>@else · {{ $row->number }}@endif @endif</span></span>
                <span class="shrink-0 text-right tabular-nums">@isset($row->off)−{{ Money::show($row->off) }}@else{{ $row->out > 0 ? Money::show($row->out) : '' }}{{ $row->in > 0 ? '+'.Money::show($row->in) : '' }}<span class="block text-xs text-gray-600">{{ __('coop_loans.show.left_loan') }} {{ Money::show($row->balance) }}</span>@endisset</span></li>@endforeach</ul></section>
    @endif
</x-layouts.panel>
