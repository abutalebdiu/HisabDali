{{-- M53.04 "From the money from abroad" on a form that writes a cost; read by Support\RemitUses::fromForm. Prints nothing without such money, without M53 or for who may not. Optional: $tickVoucher (the entry that is put right). Added by hand (batch 33). --}}
@php
    $tickHome = \App\Support\Access\CurrentBusiness::get();
    $tickMay = \App\Modules\Family\Support\Family::on($tickHome) && \App\Modules\FamilyRemits\Support\RemitUses::mayTick();
    $tickLeft = $tickMay ? \App\Modules\FamilyRemits\Support\RemitBook::left($tickHome) : 0;
    $tickHas = $tickMay && ($tickVoucher ?? null) !== null && \App\Modules\FamilyRemits\Support\RemitBook::ticked($tickHome, (string) $tickVoucher->getKey()) > 0;
    $tickOn = old('from_abroad_asked') ? (bool) old('from_abroad') : (($tickVoucher ?? null) !== null ? $tickHas : $tickMay && \App\Modules\Family\Support\Family::setting($tickHome, 'remit_tick', false));
@endphp
@if ($tickMay && ($tickLeft > 0 || $tickHas))
    <div class="mb-4"><input type="hidden" name="from_abroad_asked" value="1"><label class="flex cursor-pointer items-start gap-2"><input type="checkbox" name="from_abroad" value="1" class="mt-1" @checked($tickOn)> <span>{{ __('family_remits.tick') }}<span class="help block">{{ __('family_remits.tick_left', ['sum' => \App\Modules\Ledger\Support\Money::show($tickLeft)]) }}</span></span></label></div>
@endif
