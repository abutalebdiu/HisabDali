{{-- M59.01 Lots of animals: fields shared by the add and edit forms. Generated with hisab:crud, changed by hand (batch 36). --}}
<div class="grid gap-4 sm:grid-cols-2">
    <x-form.text name="name" :label="__('fat_lots.fields.name')" :value="$fatLot?->name" required maxlength="100" />
    <x-form.date name="starts_on" :label="__('fat_lots.fields.starts_on')" :value="$fatLot?->starts_on?->format('Y-m-d')" required />
    <x-form.date name="sell_on" :label="__('fat_lots.fields.sell_on')" :value="$fatLot?->sell_on?->format('Y-m-d')" :help="__('fat_lots.help.sell_on')" />
    <x-form.textarea name="note" :label="__('fat_lots.fields.note')" :value="$fatLot?->note" maxlength="500" />
</div>
