{{-- M48.03 Name, mobile, post, first day, day of the pay. Needs $s (MosqueStaff or null), $today. Added by hand (batch 30). --}}
@php use App\Modules\MosquePay\Support\PayHouses; @endphp
<div class="grid gap-3 sm:grid-cols-2">
    <x-form.text name="name" :label="PayHouses::say('fields.name')" :value="$s?->name()" maxlength="100" required />
    <x-form.mobile name="mobile" :label="PayHouses::say('fields.mobile')" :value="$s?->party?->mobile" />
    <x-form.select name="post" :label="PayHouses::say('fields.post')" :options="PayHouses::posts()" :value="$s?->post" required />
    <x-form.text name="post_words" :label="PayHouses::say('fields.post_words')" :value="$s?->post_words" maxlength="60" :help="PayHouses::say('people.post_help')" />
    <x-form.date name="from" :label="PayHouses::say('fields.from')" :value="$s?->from_on?->toDateString() ?? $today" required />
    @if (($chambers = PayHouses::places()) !== [])<x-form.select name="place" :label="__('chamber_places.which')" :options="['' => __('chamber_places.for_all')] + $chambers" :value="$s?->place_id" :help="PayHouses::say('people.place_help')" />@endif
    <x-form.number name="pay_day" :decimals="0" :label="PayHouses::say('fields.pay_day')" :value="$s?->pay_day" :help="PayHouses::say('people.pay_day_help')" />
</div>
