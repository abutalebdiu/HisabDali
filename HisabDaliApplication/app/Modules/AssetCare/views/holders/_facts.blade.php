{{-- M33.04 When, in what condition, what the meter shows, a note. Needs $kind, $meter. Added by hand (batch 21). --}}
@php use App\Modules\AssetCare\Models\AssetAssignment; use App\Support\Display; use Illuminate\Support\Carbon; @endphp
<x-form.text type="datetime-local" name="at" :label="__('asset_care.fields.at')" :value="now('Asia/Dhaka')->format('Y-m-d\TH:i')" required />
<x-form.select name="state" :label="__('asset_care.fields.state')" :options="collect(AssetAssignment::STATES)->mapWithKeys(fn ($s) => [$s => __('asset_care.asset_states.'.$s)])->all()" />
@if ($kind)
    <x-form.number name="value" :label="__('asset_care.fields.value').' ('.__('asset_care.kinds.'.$kind).')'" :decimals="1"
        :help="$meter ? __('asset_care.help.value', ['value' => Display::quantity($meter['value']), 'unit' => __('asset_care.kinds.'.$kind), 'day' => Display::date(Carbon::parse($meter['on']))]) : null" />
@endif
<x-form.textarea name="note" :label="__('asset_care.fields.note')" maxlength="300" />
