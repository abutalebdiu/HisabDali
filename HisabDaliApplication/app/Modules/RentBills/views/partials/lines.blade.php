{{-- M55.03 The lines of a bill as they were. Needs $lines. Added by hand (batch 34). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Modules\RentBills\Support\RentBills; use App\Modules\RentCharges\Support\MeterSheet; use App\Support\Display; @endphp
<ul class="divide-y divide-gray-100 text-sm">
    @foreach ($lines as $l)
        <li class="flex justify-between gap-3 py-2"><span class="min-w-0 break-words">{{ RentBills::called($l) }}
            @if (isset($l['units']))<span class="block text-xs text-gray-600">{{ __('rent_bills.form.reading_line', ['units' => MeterSheet::units($l['units']), 'price' => '৳'.MeterSheet::units((string) ($l['price'] ?? 0))]) }}@if (($l['fixed'] ?? 0) > 0) + {{ __('rent_bills.form.plus', ['sum' => SheetList::sum($l['fixed'])]) }}@endif @if (($l['vat'] ?? 0) > 0) + {{ __('rent_bills.form.vat', ['sum' => SheetList::sum($l['vat'])]) }}@endif @if (isset($l['was'])) · {{ __('rent_bills.form.stood', ['was' => MeterSheet::units($l['was']), 'is' => MeterSheet::units($l['is'])]) }}@endif</span>@if (isset($l['full']) && $l['full'] > $l['paisa'])<span class="block text-xs text-gray-600">{{ __('rent_bills.form.shared', ['sum' => SheetList::sum($l['full'])]) }}</span>@endif
            @elseif (isset($l['days']) && $l['days'] < $l['of'])<span class="block text-xs text-gray-600">{{ __('rent_bills.form.days', ['days' => Display::number($l['days']), 'of' => Display::number($l['of']), 'full' => SheetList::sum((int) $l['full'])]) }}</span>@endif</span>
            <span class="shrink-0 tabular-nums">{{ SheetList::sum((int) $l['paisa']) }}</span></li>
    @endforeach
</ul>
