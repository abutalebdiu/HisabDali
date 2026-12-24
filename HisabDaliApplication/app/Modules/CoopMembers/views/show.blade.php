{{-- M49.01 One member of an association: facts, fee and shares, savings and loans of the other parts, leaving. Needs what CoopMemberController::show gives. Added by hand (batch 30). --}}
@php
    use App\Modules\CommunityPeople\Support\PeopleList; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Facades\Route;
    $p = fn (string $k, array $v = []) => __('community_people.'.$k, $v); $w = fn (string $k, array $v = []) => __('coop_members.'.$k, $v); $until = $beside->member_until;
    $nominee = implode(', ', array_filter([$row->nominee_name, $row->nominee_relation, $row->nominee_share]));
    $ways = ['savings' => ['panel.coop_savings.back', 'saving.manage'], 'shares' => ['panel.coop_members.hand', 'share.manage'], 'loan' => ['panel.coop_loans.index', 'loan.view'], 'plan' => ['panel.coop_savings.member', 'saving.view'], 'profit' => ['panel.coop_profit.pay', 'profit.manage']];
@endphp
<x-layouts.panel :title="$party->name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.coop_members.index') }}" class="btn-link !px-0">← {{ $p('back.member') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $party->name }}</h1>
            <p class="text-gray-700">{{ implode(' · ', array_filter([$beside->number ? $p('number', ['n' => Display::number($beside->number)]) : $p('no_number'), $beside->member_since ? $p('since', ['date' => Display::date($beside->member_since)]) : null, $row->group?->label()])) }}</p>
            @unless ($now)<p class="mt-1 font-medium text-amber-800">{{ $p('former.member') }}@if ($until) {{ $p('until', ['date' => Display::date($until)]) }}@if ($beside->member_end_reason): {{ $beside->member_end_reason }}@endif @endif</p>@endunless</div>
        <div class="flex flex-wrap gap-2">
            @if ($mayTake)<a href="{{ route('panel.coop_members.take', $party) }}" class="btn-primary">{{ $w('take.button') }}</a>@endif
            @if (Route::has('panel.coop_passbook.show') && Access::allows('community.association.passbook.view'))<a href="{{ route('panel.coop_passbook.show', $party) }}" class="btn-secondary">{{ $w('passbook') }}</a>@endif
            @if ($may)@unless ($now)<form method="POST" action="{{ route('panel.coop_members.resume', $party) }}">@csrf<button type="submit" class="btn-primary">{{ $p('resume.member') }}</button></form>@endunless<a href="{{ route('panel.coop_members.edit', $party) }}" class="btn-secondary">{{ __('ui.edit') }}</a>@endif
        </div>
    </div>
    <section class="card mb-4 max-w-3xl">
        <h2 class="font-semibold">{{ $w('shares.title') }}</h2>
        <dl class="mt-2 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            <div><dt class="text-gray-600">{{ $w('columns.shares') }}</dt><dd class="text-lg font-semibold">{{ $shares['count'] > 0 ? $w('shares_n', ['n' => Display::number($shares['count'])]) : $w('no_shares') }}</dd></div>
            <div><dt class="text-gray-600">{{ $w('shares.paid') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($shares['paisa']) }}</dd></div>
            @if ($shares['due'] > 0)<div><dt class="text-gray-600">{{ $w('shares.due') }}</dt><dd class="font-semibold tabular-nums text-amber-800">{{ Money::show($shares['due']) }}</dd></div>@endif
            <div><dt class="text-gray-600">{{ $w('shares.fee_paid') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($fee) }}</dd>@if ($now && $feeLeft)<dd class="text-xs text-amber-800">{{ $w('take.fee_left', ['sum' => Money::show($feeLeft)]) }}</dd>@endif</div>
        </dl>
        @if ($fifth)<p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('shares.fifth', ['name' => $party->name]) }}</p>@endif
        @if ($shares['count'] > 0)<p class="mt-3 flex flex-wrap gap-2 text-sm"><a href="{{ route('panel.coop_members.certificate', $party) }}" class="btn-secondary">{{ $w('shares.certificate') }}</a>@if ($mayHand)<a href="{{ route('panel.coop_members.hand', $party) }}" class="btn-secondary">{{ $w('hand.button') }}</a>@unless ($registered)<a href="{{ route('panel.coop_members.back', $party) }}" class="btn-secondary">{{ $w('back.button') }}</a>@endunless @endif</p>@endif
        <details class="mt-3" @if ($entries->count() <= 5) open @endif><summary class="cursor-pointer text-sm font-medium">{{ $w('moves.title') }}</summary>
            @if ($entries->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ $w('moves.none') }}</p>
            @else<ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($entries as $e)
                <li class="flex items-start justify-between gap-3 py-2"><span><span class="block">{{ $e['words'] }}@if ($e['count'] !== 0) ({{ $w('shares_n', ['n' => Display::number(abs($e['count']))]) }})@endif</span><span class="text-gray-600">{{ Display::date($e['voucher']->voucher_date) }} · <a href="{{ route('panel.coop_members.receipt', $e['voucher']) }}" class="underline">{{ $w('moves.receipt') }} {{ Display::digits((string) $e['voucher']->number) }}</a>@unless ($e['stands']) · <span class="text-red-700">{{ $w('moves.undone') }}</span>@endunless</span></span>
                    <span @class(['shrink-0 tabular-nums', 'text-gray-400 line-through' => ! $e['stands']])>{{ Money::show($e['sum']) }}</span></li>
            @endforeach</ul>@endif</details>
    </section>
    @allowed('community.association.saving.view')@includeIf('coop_savings::partials.member', ['party' => $party])@endallowed
    @allowed('community.association.loan.view')@includeIf('coop_loans::partials.member', ['party' => $party])@endallowed
    @allowed('community.association.profit.view')@includeIf('coop_profit::partials.member', ['party' => $party])@endallowed
    <section class="card mb-4 max-w-3xl">
        <dl class="grid gap-3 text-sm sm:grid-cols-2">
            @if ($mobiles)<div><dt class="text-gray-600">{{ $p('fields.mobile') }}</dt><dd class="font-medium">@if ($party->mobile)<a href="tel:{{ $party->mobile }}" class="underline">{{ PeopleList::mobile($party->mobile) }}</a>@else{{ $p('not_written') }}@endif</dd></div>@endif
            @foreach ([[$p('fields.village'), implode(', ', array_filter([$party->address, $party->village]))], [$w('fields.guardian'), $row->guardian], [$w('fields.occupation'), $row->occupation], [$w('nominee'), $nominee], [$w('fields.introducer_id'), $row->introducer?->name]] as [$label, $value])
                <div><dt class="text-gray-600">{{ $label }}</dt><dd class="font-medium">{{ $value ?: $p('not_written') }}</dd></div>
            @endforeach
            <div class="sm:col-span-2"><dt class="text-gray-600">{{ $w('fields.sms_ok') }}</dt><dd class="font-medium">@if ($row->sms_ok_on === null){{ $w('sms.never') }}@else{{ $w('sms.'.($row->sms_ok ? 'yes' : 'taken'), ['date' => Display::date($row->sms_ok_on), 'who' => $row->smsWriter?->name ?? $w('sms.somebody')]) }}@endif</dd></div>
            @if ($beside->member_note)<div class="sm:col-span-2"><dt class="text-gray-600">{{ $p('fields.note') }}</dt><dd class="whitespace-pre-line">{{ $beside->member_note }}</dd></div>@endif
        </dl>
        @if ($mobiles)<p class="mt-3 text-sm"><a href="{{ route('panel.parties.show', $party) }}" class="underline">{{ $p('in_parties') }}</a></p>@endif
    </section>
    @if ($may && $now)
        <details class="card max-w-3xl" @if ($errors->hasAny(['day', 'reason', 'end'])) open @endif><summary class="cursor-pointer font-semibold">{{ $w('leave.title') }}</summary>
            @if ($open !== [])
                <p class="mt-2 text-sm text-gray-700">{{ $w('leave.open') }}</p>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">@foreach (array_keys($open) as $what)<li>@if (Route::has($ways[$what][0]) && Access::allows('community.association.'.$ways[$what][1]))<a href="{{ match ($what) { 'loan' => route($ways[$what][0]), 'profit' => route($ways[$what][0], ['party' => $party->getKey()]), default => route($ways[$what][0], $party) } }}" class="underline">{{ $w('leave.ways.'.$what) }}</a>@else{{ $w('leave.ways.'.$what) }}@endif</li>@endforeach</ul>
            @else
                <p class="mt-2 text-sm text-gray-700">{{ $w('leave.help') }}</p>
                <form method="POST" action="{{ route('panel.coop_members.end', $party) }}" class="mt-3 space-y-3" novalidate>@csrf
                    <x-form.date name="day" :label="$w('fields.end_day')" :value="$today" required /><x-form.text name="reason" :label="$w('fields.end_reason')" maxlength="200" /><button type="submit" class="btn-danger">{{ $w('leave.button') }}</button></form>
            @endif</details>
    @endif
</x-layouts.panel>
