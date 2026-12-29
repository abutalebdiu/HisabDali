{{-- M76.02 One receipt: paper, words to copy, taking back. No name of a patient. Needs $fee, $text, $mayUndo. Added by hand (batch 44). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $live = $fee->stands(); @endphp
<x-layouts.panel :title="__('chamber_fees.receipt.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $fee->receiptLabel() }}</h1>
    @include('chamber_fees::partials.nav')
    @unless ($live)<p class="alert-error mb-3 max-w-xl">{{ __('chamber_fees.receipt.undone') }}</p>@endunless
    <div class="max-w-xl space-y-4">
        <section class="card text-sm"><p class="text-base font-medium">{{ $fee->serial->plain() }}</p><p class="text-gray-600">{{ $fee->kindLabel() }}</p>
            @if ($fee->less_paisa > 0)<p class="mt-2 flex justify-between"><span>{{ __('chamber_fees.receipt.fee') }}</span><span class="tabular-nums">{{ Money::show($fee->gross_paisa) }}</span></p><p class="flex justify-between text-gray-600"><span>{{ __('chamber_fees.receipt.less') }} ({{ __('chamber_fees.why.'.$fee->why) }})</span><span class="tabular-nums">{{ Money::show($fee->less_paisa) }}</span></p>@endif
            <p class="mt-2 flex justify-between border-t border-gray-200 pt-2 text-lg font-semibold"><span>{{ __('chamber_fees.receipt.total') }}</span><span class="tabular-nums">{{ Money::show($fee->paid_paisa) }}</span></p>
            @if ($fee->paid_paisa === 0)<p class="text-gray-600">{{ __('chamber_fees.receipt.free') }}</p>@endif
            <p class="mt-2 text-gray-600">{{ implode(' · ', array_filter([Display::date($fee->day), $fee->account?->label(), $fee->writer ? __('chamber_fees.receipt.by', ['name' => $fee->writer->name]) : null])) }}</p></section>
        <p class="flex flex-wrap gap-2"><a href="{{ route('panel.chamber_fees.receipt.print', $fee) }}" class="btn-primary">{{ __('chamber_fees.buttons.print') }}</a><a href="{{ route('panel.chamber_fees.receipt.print', [$fee, 'paper' => 'thermal80']) }}" class="btn-secondary">{{ __('chamber_fees.buttons.print_small') }}</a>@allowed('health.chamber.serial.view')<a href="{{ route('panel.chamber_serials.index') }}" class="btn-secondary">{{ __('chamber_fees.buttons.queue') }}</a>@endallowed<a href="{{ route('panel.chamber_fees.index') }}" class="btn-secondary">{{ __('chamber_fees.buttons.next') }}</a></p>
        @if ($live)
            <section class="card">@include('coop_savings::partials.copy', ['text' => $text, 'id' => 'receipt_text'])<p class="help mt-2">{{ __('chamber_fees.receipt.text_help') }}</p></section>
            @if ($mayUndo)<details class="card" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ __('chamber_fees.buttons.undo') }}</summary><p class="help mt-2">{{ __('chamber_fees.receipt.undo_help') }}</p>
                <form method="POST" action="{{ route('panel.chamber_fees.receipt.undo', $fee) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<div class="min-w-0 flex-1"><x-form.select name="reason" :label="__('chamber_fees.fields.reason')" :options="__('chamber_fees.undo_why')" required /></div><button type="submit" class="btn-danger">{{ __('chamber_fees.buttons.undo') }}</button></form></details>@endif
        @endif
    </div>
</x-layouts.panel>
