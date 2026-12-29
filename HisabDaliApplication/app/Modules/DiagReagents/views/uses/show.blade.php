{{-- M77.04 One use: for a bill or by hand. Needs $use. Added by hand (batch 45). --}}
@php use App\Modules\DiagReagents\Support\ReagentSettings; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('health.diagnostic.reagent.record'); $bills = Access::allows('health.diagnostic.bill.view'); $title = $use->bill_id === null || $bills ? $use->label() : __('diag_reagents.a_bill'); $cost = (int) $use->lines->sum('cost_paisa'); @endphp
<x-layouts.panel :title="$title">
    <a href="{{ route('panel.diag_reagents.uses') }}" class="btn-link !px-0">← {{ __('diag_reagents.nav.uses') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ Display::date($use->day) }} · {{ __('diag_reagents.states.'.$use->state) }}@if ($use->bill_id && $bills) · <a href="{{ route('panel.diag_bills.show', $use->bill_id) }}" class="btn-link !px-0 !py-0">{{ __('diag_reagents.to_bill') }}</a>@endif</p>
    @error('form')<p class="card error mb-3" role="alert">{{ $message }}</p>@enderror
    <section class="card mb-4 max-w-2xl">@if ($use->isOpen() && $may)<h2 class="mb-2 font-semibold">{{ __('diag_reagents.ask_title') }}</h2>@include('diag_reagents::partials.ask')<hr class="my-3 border-gray-100">@endif
        @include('diag_reagents::partials.lines')
        @if (ReagentSettings::seesMoney() && $cost > 0)<p class="mt-2 border-t border-gray-100 pt-2 text-right text-sm font-semibold">{{ __('diag_reagents.columns.cost') }}: {{ Money::show($cost) }}</p>@endif
        @foreach ($use->lines->pluck('voucher')->filter()->unique('id') as $v)<p class="mt-1 text-xs text-gray-600"><a href="{{ route('panel.vouchers.show', $v) }}" class="hover:underline">{{ Display::digits((string) $v->number) }}</a></p>@endforeach</section>
    @if ($may && in_array($use->state, ['done', 'short', 'skipped'], true))<details class="card max-w-2xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-semibold">{{ __('diag_reagents.undo') }}</summary><form method="POST" action="{{ route('panel.diag_reagents.uses.undo', $use) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-sm text-gray-600">{{ __($use->bill_id ? 'diag_reagents.undo_bill_help' : 'diag_reagents.undo_help') }}</p><x-form.text name="reason" :label="__('diag_reagents.fields.reason')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ __('diag_reagents.undo') }}</button></form></details>@endif
</x-layouts.panel>
