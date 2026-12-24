{{-- M49.04 The account of one member: what stands now, every line of a period, print and SMS. Needs what PassbookController::show gives. Added by hand (batch 30). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Reports\Support\ReportPeriod; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $w = fn (string $k, array $v = []) => __('coop_passbook.'.$k, $v); $query = $period->preset === 'custom' ? ['period' => 'custom', 'from' => $period->from->toDateString(), 'to' => $period->to->toDateString()] : ['period' => $period->preset];
@endphp
<x-layouts.panel :title="$w('one', ['name' => $party->name])">
    <p class="mb-2 text-sm"><a href="{{ route('panel.coop_passbook.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a>@if (Access::allows('community.association.member.view')) · <a href="{{ route('panel.coop_members.show', $party) }}" class="underline">{{ __('coop_members.receipt.member') }}</a>@endif</p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('one', ['name' => $party->name]) }}</h1>
    @if ($number)<p class="text-gray-700">{{ __('community_people.number', ['n' => Display::number($number)]) }}</p>@endif
    <dl class="card my-4 grid max-w-3xl grid-cols-2 gap-3 text-sm sm:grid-cols-3">
        <div><dt class="text-gray-600">{{ $w('saving') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($now['saving']) }}</dd></div>
        <div><dt class="text-gray-600">{{ $w('share') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($now['share']) }}</dd></div>
        @if ($loans)<div><dt class="text-gray-600">{{ $w('loan') }} ({{ $w('loan_help') }})</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($now['loan']) }}</dd></div>@endif
        @if ($profit)<div><dt class="text-gray-600">{{ $w('profit') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($profit) }}</dd></div>@endif
    </dl>
    @unless ($loans)<p class="help mb-3">{{ $w('no_loans') }}</p>@endunless
    <p class="mb-3 flex flex-wrap items-center gap-2 text-sm"><a href="{{ route('panel.coop_passbook.print', [$party, 'new' => 1]) }}" class="btn-primary">{{ $w('print.new') }}</a><a href="{{ route('panel.coop_passbook.print', [$party, ...$query]) }}" class="btn-secondary">{{ $w('print.period') }}</a>
        @if (Access::allows('community.association.passbook.sms'))<a href="{{ route('panel.coop_passbook.sms', ['party' => $party->getKey()]) }}" class="btn-secondary">{{ $w('sms.title') }}</a>@endif
        <span class="text-gray-600">{{ $printed ? $w('print.last', ['date' => Display::date($printed->timezone('Asia/Dhaka'))]) : $w('print.never') }}</span></p>
    <form method="GET" action="{{ route('panel.coop_passbook.show', $party) }}" class="mb-3 flex gap-2 overflow-x-auto pb-1" aria-label="{{ __('reports.period.label') }}">
        @foreach (ReportPeriod::presets() as $p)@if (! in_array($p, ['custom', 'today', 'yesterday'], true))<button type="submit" name="period" value="{{ $p }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $period->preset === $p, 'border-gray-200 text-gray-700' => $period->preset !== $p])>{{ __('reports.presets.'.$p) }}</button>@endif @endforeach
    </form>
    <form method="GET" action="{{ route('panel.coop_passbook.show', $party) }}" class="mb-3 flex flex-wrap items-end gap-2"><input type="hidden" name="period" value="custom">
        <div><label for="pb_from" class="label">{{ __('reports.from') }}</label><input type="date" id="pb_from" name="from" value="{{ $period->inputFrom ?? $period->from->toDateString() }}" class="input"></div><div><label for="pb_to" class="label">{{ __('reports.to') }}</label><input type="date" id="pb_to" name="to" value="{{ $period->inputTo ?? $period->to->toDateString() }}" class="input"></div><button type="submit" class="btn-secondary">{{ __('reports.show') }}</button></form>
    @if ($book !== null)
        <section class="card max-w-3xl !p-0 text-sm">
            @php $stand = fn (array $s) => implode(' · ', array_filter([$w('saving').' '.Money::show($s['saving']), $s['share'] !== 0 ? $w('share').' '.Money::show($s['share']) : null, $loans && $s['loan'] !== 0 ? $w('loan').' '.Money::show($s['loan']) : null, ($s['profit'] ?? 0) !== 0 ? $w('profit').' '.Money::show($s['profit']) : null])); @endphp
            <p class="flex justify-between gap-3 border-b border-gray-100 px-4 py-2 text-gray-600"><span>{{ $w('before') }}</span><span class="text-right tabular-nums">{{ $stand($book['before']) }}</span></p>
            @if ($book['lines']->isEmpty())<p class="px-4 py-3 text-gray-600">{{ $w('none') }}</p>
            @else<ul class="divide-y divide-gray-100">@foreach ($book['lines'] as $l)
                @php $sums = array_filter([[$w('lines.in'), $l->saving_in, false], [$w('lines.out'), $l->saving_out, true], [$w('share'), $l->share, false], [$w('lines.fee'), $l->fee, false], [$w('lines.fine'), $l->fine, false], [$w('lines.loan_out'), $l->loan_out, false], [$w('lines.loan_in'), $l->loan_in, false], [$w($l->profit > 0 ? 'lines.profit_in' : 'lines.profit_out'), abs($l->profit), false]], fn ($s) => $s[1] !== 0); @endphp
                <li class="flex items-start justify-between gap-3 px-4 py-2"><span><span class="block font-medium">{{ $l->words }}</span><span class="text-gray-600">{{ Display::date(Carbon::parse($l->day)) }}@if ($l->number !== '') · {{ $l->number }}@endif</span></span>
                    <span class="shrink-0 text-right tabular-nums">@foreach ($sums as [$label, $sum])<span class="block font-semibold">{{ $label }} {{ $sum < 0 ? '−' : '' }}{{ Money::show(abs($sum)) }}</span>@endforeach<span class="block text-xs text-gray-600">{{ $l->loan_out !== 0 || $l->loan_in !== 0 ? $w('loan').' '.Money::show($l->loan) : ($l->profit !== 0 && $l->saving_in === 0 ? $w('profit').' '.Money::show($l->profit_left) : $w('saving').' '.Money::show($l->saving)) }}</span></span></li>
            @endforeach</ul>@endif
            <p class="flex justify-between gap-3 border-t border-gray-200 px-4 py-2 font-semibold"><span>{{ $w('after') }}</span><span class="text-right tabular-nums">{{ $stand($book['after']) }}</span></p>
        </section>
    @else<p class="error">{{ __('reports.period.errors.'.$period->error, ['years' => Display::number(\App\Modules\Reports\Support\ReportSettings::get('report.max_years'))]) }}</p>@endif
    @allowed('community.association.saving.view')@includeIf('coop_savings::partials.member', ['party' => $party])@endallowed
</x-layouts.panel>
