{{-- M84.05 The four fields of one warranty. Needs $key ("all" or a job line id), $row, $covers, $job. Added by hand (batch 47). --}}
<div class="mt-1 grid grid-cols-2 gap-3">
    <x-form.number :name="'warranty['.$key.'][days]'" :label="__('garage_warranties.fields.days')" :value="$row['days']" :decimals="0" />
    @if ($job->km !== null)<x-form.number :name="'warranty['.$key.'][km]'" :label="__('garage_warranties.fields.km')" :value="$row['km']" :decimals="0" />@endif
    <x-form.select :name="'warranty['.$key.'][covers]'" :label="__('garage_warranties.fields.covers')" :value="$row['covers']" :options="$covers" />
    <x-form.text :name="'warranty['.$key.'][words]'" :label="__('garage_warranties.fields.words')" :value="$row['words']" maxlength="200" :placeholder="__('garage_warranties.bill.words_hint')" />
</div>
