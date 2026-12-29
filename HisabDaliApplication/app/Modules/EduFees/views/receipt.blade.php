{{-- M73.02, M74.02 One receipt: for whom and what, paper, words to copy, taking back. Needs what EduReceiptController::show gives. Added by hand (batch 43). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; $live = $receipt->stands(); @endphp
<x-layouts.panel :title="__('edu_fees.receipt.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('edu_fees.receipt.title') }} {{ Display::digits($receipt->number()) }}</h1>
    @include('edu_fees::partials.nav')
    @if (! $live)<p class="alert-error mb-3 max-w-2xl">{{ __('edu_fees.receipt.undone') }}</p>@endif
    <div class="max-w-2xl space-y-4">
        <section class="card text-sm"><p class="text-gray-600">{{ Display::date($receipt->day) }}</p>@if ($may['students'])<p class="text-base font-medium">{{ $receipt->party?->name }}</p>@endif
            @foreach ($lines as $of)<h2 class="mt-3 font-semibold">{{ $who($of->first()->charge->student) }} <span class="font-normal text-gray-600">{{ $of->first()->charge->student->plain() }}</span></h2>
                <ul class="divide-y divide-gray-100">@foreach ($of as $l)<li class="flex justify-between gap-3 py-1.5"><span>{{ $l->charge->label() }}@if (! $school && $l->charge->group) <span class="text-gray-600">({{ $l->charge->group->label() }})</span>@endif</span><span class="tabular-nums">{{ SheetList::sum($l->amount_paisa) }}</span></li>@endforeach</ul>@endforeach
            <p class="mt-2 flex justify-between border-t border-gray-200 pt-2 text-base font-semibold"><span>{{ __('edu_fees.receipt.total') }}</span><span class="tabular-nums">{{ SheetList::sum($receipt->amount_paisa) }}</span></p>
            <p class="mt-2 text-gray-600">{{ $receipt->account?->optionLabel() }}@if ($receipt->writer) · {{ __('edu_fees.receipt.by', ['name' => $receipt->writer->name]) }}@endif</p>
            <p @class(['mt-1', 'text-amber-800' => $owed > 0])>{{ $owed > 0 ? __('edu_fees.receipt.owed_now', ['sum' => SheetList::sum($owed)]) : __('edu_fees.owes_nothing') }}</p></section>
        <p class="flex flex-wrap gap-2"><a href="{{ $to('fees.receipt.print', $receipt) }}" class="btn-primary">{{ __('edu_fees.buttons.print') }}</a><a href="{{ $to('fees.receipt.print', [$receipt, 'paper' => 'thermal80']) }}" class="btn-secondary">{{ __('edu_fees.buttons.print_small') }}</a>@if ($may['take'])<a href="{{ $to('fees.take', $receipt->party_id) }}" class="btn-secondary">{{ __('edu_fees.buttons.more') }}</a>@endif<a href="{{ $to('fees.index') }}" class="btn-secondary">{{ __('edu_fees.buttons.next') }}</a></p>
        @if ($live)
            @includeIf('edu_messages::partials.after_receipt', ['receipt' => $receipt, 'house' => $house])
            <section class="card">@include('coop_savings::partials.copy', ['text' => $text, 'id' => 'receipt_text'])</section>
            @if ($mayUndo)<details class="card"><summary class="cursor-pointer text-sm text-red-700">{{ __('edu_fees.buttons.undo') }}</summary><p class="help mt-2">{{ __('edu_fees.receipt.undo_help') }}</p>
                <form method="POST" action="{{ $to('fees.receipt.undo', $receipt) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<div class="min-w-0 flex-1"><x-form.select name="reason" :label="__('edu_fees.fields.why')" :options="__('edu_fees.undo_why')" required /></div><button type="submit" class="btn-danger">{{ __('edu_fees.buttons.undo') }}</button></form></details>@endif
        @endif
    </div>
</x-layouts.panel>
