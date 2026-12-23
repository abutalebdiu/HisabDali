{{-- M42.05 One use: for a bill or by hand. Needs $use. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\SalonSupplies\Support\SupplySettings; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('service.salon.supply.create'); $vouchers = $use->lines->pluck('voucher')->filter()->unique('id'); $title = $use->bill ? __('salon_supplies.bill', ['number' => Display::digits((string) $use->bill->voucher?->number)]) : __('salon_supplies.by_hand'); @endphp
<x-layouts.panel :title="$title">
    <a href="{{ route('panel.salon_supplies.index') }}" class="btn-link !px-0">← {{ __('salon_supplies.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($use->day), $use->bill?->party?->name, $use->note, __('salon_supplies.states.'.$use->state)])) }}@if ($use->bill) @allowed('service.salon.bill.view') · <a href="{{ route('panel.salon_bills.show', $use->bill) }}" class="btn-link !px-0">{{ __('salon_supplies.to_bill') }}</a>@endallowed @endif</p>
    @error('form')<p class="card error mb-3" role="alert">{{ $message }}</p>@enderror
    <section class="card mb-4 max-w-2xl">@if ($use->isOpen() && $may)<h2 class="mb-2 font-semibold">{{ __('salon_supplies.ask_title') }}</h2>@include('salon_supplies::partials.ask', ['from' => null])<hr class="my-3 border-gray-100">@endif
        @include('salon_supplies::partials.lines')
        @if (SupplySettings::seesMoney() && $use->lines->sum('cost_paisa') > 0)<p class="mt-2 border-t border-gray-100 pt-2 text-right text-sm font-semibold">{{ __('salon_supplies.columns.cost') }}: {{ Money::show((int) $use->lines->sum('cost_paisa')) }}</p>@endif
        @foreach ($vouchers as $v)<p class="mt-1 text-xs text-gray-600"><a href="{{ route('panel.vouchers.show', $v) }}" class="hover:underline">{{ Display::digits((string) $v->number) }}</a></p>@endforeach</section>
    @if ($may && in_array($use->state, ['done', 'short', 'skipped'], true))
        <details class="card max-w-2xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-semibold">{{ __('salon_supplies.undo') }}</summary>
            <form method="POST" action="{{ route('panel.salon_supplies.undo', $use) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-sm text-gray-600">{{ __($use->salon_bill_id ? 'salon_supplies.undo_bill_help' : 'salon_supplies.undo_help') }}</p><x-form.text name="reason" :label="__('salon_supplies.fields.reason')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ __('salon_supplies.undo') }}</button></form></details>
    @endif
</x-layouts.panel>
