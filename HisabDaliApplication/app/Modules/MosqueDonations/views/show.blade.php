{{-- M48.02 One gift: what was written, the receipt, a text to copy, taking back. Needs $d, $v, $papers, $text, $project, $funds, $blocked, $reason. Added by hand (batch 30). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\Funds\Support\Funds; use App\Modules\Ledger\Support\Money; use App\Modules\MosqueDonations\Support\DonationList; use App\Modules\MosqueDonations\Support\DonationSettings; use App\Support\Access\Access; use App\Support\Display;
    $w = fn (string $k, array $x = []) => __('mosque_donations.'.$k, $x); $box = $d->kind === 'box'; $title = $w('one.title', ['number' => $v->number]);
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mosque_donations.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="text-lg font-semibold">{{ $title }}</h1>
    @unless ($d->counts())<p class="card my-3 max-w-2xl text-red-700" role="alert">{{ $w('one.reversed', ['reason' => $v->reversal_reason]) }}</p>@endunless
    <section class="card my-3 max-w-2xl">
        <p @class(['text-2xl font-semibold', 'line-through text-gray-500' => ! $d->counts()])>{{ Money::show((int) $v->total_paisa) }}</p>
        <p class="mt-1 text-base">{{ $box ? $d->box : $v->party?->name }} · {{ $d->kindLabel() }}</p>
        <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
            <div><dt class="text-gray-600">{{ $w('fields.day') }}</dt><dd class="font-medium">{{ Fmt::date($v->voucher_date->toDateString()) }}</dd></div>
            <div><dt class="text-gray-600">{{ $w('one.came') }}</dt><dd class="font-medium">{{ DonationList::account($v) }}</dd></div>
            @if ($funds)<div><dt class="text-gray-600">{{ $w('one.fund') }}</dt><dd class="font-medium">{{ Funds::name($v->fund_id) }}</dd></div>@endif
            @if ($project)<div><dt class="text-gray-600">{{ $w('one.project') }}</dt><dd class="font-medium">{{ $project }}</dd></div>@endif
            @if ($box)<div class="sm:col-span-2"><dt class="text-gray-600">{{ $w('one.counted') }}</dt><dd class="font-medium">{{ implode(', ', (array) $d->counted_by) }}@if (count((array) $d->counted_by) === 1) <span class="text-amber-800">({{ $w('box.one_mark') }})</span>@endif</dd></div>@endif
            @if ($d->notes)<div class="sm:col-span-2"><dt class="text-gray-600">{{ $w('fields.notes') }}</dt><dd>@foreach (collect($d->notes)->sortKeysDesc() as $value => $n)<span class="mr-3 inline-block">৳{{ Display::number($value) }} × {{ Display::number($n) }}</span>@endforeach</dd></div>@endif
            @if ($v->notes)<div class="sm:col-span-2"><dt class="text-gray-600">{{ $w('fields.words') }}</dt><dd>{{ $v->notes }}</dd></div>@endif
            <div><dt class="text-gray-600">{{ $w('one.by') }}</dt><dd>{{ $d->creator?->name }}</dd></div>
        </dl>
        @if ($d->hide_name)<p class="mt-3 text-sm text-gray-600">{{ $w('one.hidden') }}</p>@endif
        <div class="mt-4 flex flex-wrap gap-2">@foreach ($papers as $i => $paper)<a href="{{ route('panel.mosque_donations.receipt', [$d, 'paper' => $paper]) }}" target="_blank" rel="noopener" @class(['btn-primary' => $i === 0, 'btn-secondary' => $i > 0])>{{ $w('actions.print') }}: {{ $w('papers.'.$paper) }}</a>@endforeach</div>
        <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
            @allowed('community.mosque.donation.record')<a href="{{ route($box ? 'panel.mosque_donations.box' : 'panel.mosque_donations.create') }}" class="underline">{{ $box ? $w('actions.box') : $w('actions.next') }}</a>@endallowed
            @if ($v->party_id && ! \App\Modules\CommunityPeople\Support\People::row($v->party)->nameless)<a href="{{ route('panel.mosque_donations.statement', $v->party_id) }}" class="underline">{{ $w('one.giver_page') }}</a>@endif
            <a href="{{ route('panel.vouchers.show', $v) }}" class="underline">{{ $w('one.voucher') }}</a></p>
    </section>
    @if ($text)<section class="card mb-3 max-w-2xl"><h2 class="font-semibold">{{ $w('one.text') }}</h2><p class="help mb-2">{{ $w('one.text_help') }}</p>@include('free_invoices::partials.copy_text', ['text' => $text, 'id' => 'thanks', 'label' => $w('one.text')])</section>@endif
    @if ($d->counts() && Access::allows('community.mosque.donation.manage'))
        <details class="card max-w-2xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ $w('undo.title') }}</summary>
            @if ($blocked)<p class="mt-2 text-sm text-amber-800">{{ $blocked }}</p>
            @else<form method="POST" action="{{ route('panel.mosque_donations.reverse', $d) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-sm text-gray-700">{{ $w('undo.help') }}</p><x-form.text name="reason" :label="$w('fields.reason')" :help="$w('undo.reason_help', ['n' => Display::number($reason[0])])" :maxlength="$reason[1]" required /><button type="submit" class="btn-danger">{{ $w('undo.title') }}</button></form>@endif</details>
    @endif
</x-layouts.panel>
