{{-- M51.02 One entry of money given: what was written, the receipt, a text to copy, taking back. Needs $g, $v, $papers, $text, $project, $fund, $nameless, $blocked, $reason. Added by hand (batch 31). --}}
@php
    use App\Modules\ClubGifts\Support\GiftList; use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $w = fn (string $k, array $x = []) => __('club_gifts.'.$k, $x); $title = $w('one.title', ['number' => $v->number]);
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.club_gifts.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="text-lg font-semibold">{{ $title }}</h1>
    @unless ($g->counts())<p class="card my-3 max-w-2xl text-red-700" role="alert">{{ $w('one.reversed', ['reason' => $v->reversal_reason]) }}</p>@endunless
    <section class="card my-3 max-w-2xl">
        <p @class(['text-2xl font-semibold', 'line-through text-gray-500' => ! $g->counts()])>{{ Money::show((int) $v->total_paisa) }}</p>
        <p class="mt-1 text-base">{{ $v->party?->name }} · {{ $g->kindLabel() }}</p>
        <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
            <div><dt class="text-gray-600">{{ $w('fields.day') }}</dt><dd class="font-medium">{{ Fmt::date($v->voucher_date->toDateString()) }}</dd></div>
            <div><dt class="text-gray-600">{{ $w('one.came') }}</dt><dd class="font-medium">{{ GiftList::account($v) }}</dd></div>
            @if ($project)<div><dt class="text-gray-600">{{ $w('fields.operation_id') }}</dt><dd class="font-medium">{{ $project }}</dd></div>@endif
            @if ($fund)<div><dt class="text-gray-600">{{ $w('fields.fund_id') }}</dt><dd class="font-medium">{{ $fund }}</dd></div>@endif
            @if ($g->grant)<div><dt class="text-gray-600">{{ $w('fields.grant_id') }}</dt><dd><a href="{{ route('panel.club_grants.show', $g->grant) }}" class="underline">{{ $g->grant->name }}</a></dd></div>@endif
            @if ($g->foreign_from)<div><dt class="text-gray-600">{{ __('club_people.fields.donor_from') }}</dt><dd>{{ __('club_people.abroad.'.$g->foreign_from) }}, {{ $g->foreign_country }}</dd></div><div><dt class="text-gray-600">{{ __('club_foreign.fields.approval_no') }}</dt><dd>{{ $g->approval_no }}, {{ Display::date($g->approval_on) }}</dd></div>@endif
            @if ($v->notes)<div class="sm:col-span-2"><dt class="text-gray-600">{{ $w('fields.words') }}</dt><dd>{{ $v->notes }}</dd></div>@endif
            <div><dt class="text-gray-600">{{ $w('one.by') }}</dt><dd>{{ $g->creator?->name }}</dd></div>
        </dl>
        @if ($g->hide_name)<p class="mt-3 text-sm text-gray-600">{{ $w('one.hidden') }}</p>@endif
        <div class="mt-4 flex flex-wrap gap-2">@foreach ($papers as $i => $paper)<a href="{{ route('panel.club_gifts.receipt', [$g, 'paper' => $paper]) }}" target="_blank" rel="noopener" @class(['btn-primary' => $i === 0, 'btn-secondary' => $i > 0])>{{ $w('actions.print') }}: {{ $w('papers.'.$paper) }}</a>@endforeach</div>
        <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
            @allowed('community.club.gift.record')<a href="{{ $g->kind === 'foreign' ? route('panel.club_gifts.foreign.create') : route('panel.club_gifts.create', ['kind' => $g->kind]) }}" class="underline">{{ $w('actions.next') }}</a>@endallowed
            @unless ($nameless)<a href="{{ route('panel.club_gifts.statement', $v->party_id) }}" class="underline">{{ $w('one.giver_page') }}</a>@endunless
            <a href="{{ route('panel.vouchers.show', $v) }}" class="underline">{{ $w('one.voucher') }}</a></p>
    </section>
    @if ($text)<section class="card mb-3 max-w-2xl"><h2 class="font-semibold">{{ $w('one.text') }}</h2><p class="help mb-2">{{ $w('one.text_help') }}</p>@include('free_invoices::partials.copy_text', ['text' => $text, 'id' => 'thanks', 'label' => $w('one.text')])</section>@endif
    @if ($g->counts() && Access::allows('community.club.gift.manage'))
        <details class="card max-w-2xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ $w('undo.title') }}</summary>
            @if ($blocked)<p class="mt-2 text-sm text-amber-800">{{ $blocked }}</p>
            @else<form method="POST" action="{{ route('panel.club_gifts.reverse', $g) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-sm text-gray-700">{{ $w('undo.help') }}</p><x-form.text name="reason" :label="$w('fields.reason')" :help="$w('undo.reason_help', ['n' => Display::number($reason[0])])" :maxlength="$reason[1]" required /><button type="submit" class="btn-danger">{{ $w('undo.title') }}</button></form>@endif</details>
    @endif
</x-layouts.panel>
