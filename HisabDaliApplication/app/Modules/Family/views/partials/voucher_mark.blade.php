{{-- M53.02 On the page of a voucher (Vouchers): whose cost it is, who paid or gave. Needs $voucher; the page is open only to who sees everything. Added by hand (batch 32). --}}
@php
    $familyMark = \App\Modules\Family\Models\FamilyMark::query()->with(['member', 'payer'])->find($voucher->id);
    $familySees = $familyMark !== null && \App\Modules\Family\Support\FamilyRights::mine()->seesAll();
@endphp
@if ($familySees)
    <p class="mb-4 text-sm">
        @if ($voucher->voucher_type !== 'family_give'){{ __('family.mark.for', ['name' => $familyMark->member?->name ?? __('family.costs.common')]) }}.@endif
        @if ($familyMark->payer){{ __('family.mark.'.($voucher->voucher_type === 'family_give' ? 'gave' : 'paid'), ['name' => $familyMark->payer->name]) }}.@endif
    </p>
@endif
