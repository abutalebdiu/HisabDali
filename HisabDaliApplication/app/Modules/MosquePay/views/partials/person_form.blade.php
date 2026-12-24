{{-- M48.03 Name, mobile, post, first day, day of the pay. Needs $s (MosqueStaff or null), $today. Added by hand (batch 30). --}}
<div class="grid gap-3 sm:grid-cols-2">
    <x-form.text name="name" :label="__('mosque_pay.fields.name')" :value="$s?->name()" maxlength="100" required />
    <x-form.mobile name="mobile" :label="__('mosque_pay.fields.mobile')" :value="$s?->party?->mobile" />
    <x-form.select name="post" :label="__('mosque_pay.fields.post')" :options="__('mosque_pay.posts')" :value="$s?->post" required />
    <x-form.text name="post_words" :label="__('mosque_pay.fields.post_words')" :value="$s?->post_words" maxlength="60" :help="__('mosque_pay.people.post_help')" />
    <x-form.date name="from" :label="__('mosque_pay.fields.from')" :value="$s?->from_on?->toDateString() ?? $today" required />
    <x-form.number name="pay_day" :decimals="0" :label="__('mosque_pay.fields.pay_day')" :value="$s?->pay_day" :help="__('mosque_pay.people.pay_day_help')" />
</div>
