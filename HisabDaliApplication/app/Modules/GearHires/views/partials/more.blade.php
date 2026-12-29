{{-- M68.05 Carrying, place, deposit asked, discount, note on the form of a hire. Needs $hire (null = new), $own. Added by hand (batch 41). --}}
@php use App\Modules\Ledger\Support\Money; $taka = fn (?int $p) => ! $p ? null : rtrim(rtrim(Money::toTaka($p), '0'), '.'); @endphp
<div class="space-y-3">
    <x-form.text name="place" :label="__('gear_hires.fields.place')" :value="$hire?->place" maxlength="300" />
    <div class="grid grid-cols-2 gap-3"><x-form.text name="carry_words" :label="__('gear_hires.fields.carry_words')" :value="$hire?->carry_words" maxlength="120" /><x-form.number name="carry" :label="__('gear_hires.fields.carry')" :value="$taka($hire?->carry_paisa)" /></div>
    <x-form.number name="deposit_asked" :label="__('gear_hires.fields.deposit_asked')" :value="$taka($hire?->deposit_asked_paisa)" :help="__('gear_hires.form.deposit_help')" />
    @if ($own)<div class="grid grid-cols-2 gap-3"><x-form.number name="discount_value" :label="__('gear_hires.fields.discount_value')" :value="$hire?->discount_value === null ? null : rtrim(rtrim((string) $hire->discount_value, '0'), '.')" /><x-form.select name="discount_type" :label="__('gear_hires.fields.discount_type')" :options="__('gear_hires.discount_types')" :value="$hire?->discount_type ?? 'amount'" /></div>@endif
    <x-form.textarea name="note" :label="__('gear_hires.fields.note')" :value="$hire?->note" maxlength="500" />
</div>
