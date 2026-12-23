{{-- M45.05 One bill in a list. Needs $bill, $worths, $dues, $withProject. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $id = (string) $bill->getKey(); $due = $dues[$id] ?? 0; @endphp
<li><a href="{{ route('panel.con_bills.show', $bill) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
    <span class="min-w-0"><span class="font-medium">{{ $bill->label() }}</span>@if ($withProject)<span class="block text-sm text-gray-700">{{ $bill->project->label() }}</span>@endif
        <span class="block text-xs text-gray-600">{{ Display::date($bill->billed_on) }}</span></span>
    <span class="shrink-0 text-right text-sm"><span class="block font-semibold tabular-nums">{{ Money::show($worths[$id]['this'] ?? $bill->claim_paisa) }}</span>
        <span class="mt-1 block">@include('con_bills::partials.state')</span>
        @if ($bill->isCertified())<span @class(['mt-1 block text-xs', 'text-amber-800' => $due > 0, 'text-gray-600' => $due <= 0])>{{ $due > 0 ? __('con_bills.due_of', ['amount' => Money::show($due)]) : __('con_bills.paid_off') }}</span>@endif</span>
</a></li>
