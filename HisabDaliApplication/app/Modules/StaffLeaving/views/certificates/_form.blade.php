{{-- M79.11 The words of a paper. Needs $kind, $values. Added by hand (batch 26). --}}
<div class="grid gap-4 sm:grid-cols-2">
    <x-form.select name="language" :label="__('staff_certificates.fields.language')" :options="__('staff_certificates.languages')" :value="$values['language']" required />
    <x-form.text name="name" :label="__('staff_certificates.fields.name')" :value="$values['name']" maxlength="100" :help="__('staff_certificates.help.name')" required />
    <x-form.text name="post" :label="__('staff_certificates.fields.post')" :value="$values['post']" maxlength="80" />
    <x-form.date name="from_day" :label="__('staff_certificates.fields.from_day')" :value="$values['from_day']" required />
    @if ($kind !== 'working')<x-form.date name="to_day" :label="__('staff_certificates.fields.to_day')" :value="$values['to_day']" required />@endif
    @if ($kind !== 'no_dues')
        <x-form.text name="work" :label="__('staff_certificates.fields.work')" :value="$values['work']" maxlength="300" :help="__('staff_certificates.help.work')" />
        <x-form.select name="conduct" :label="__('staff_certificates.fields.conduct')" :options="__('staff_certificates.conduct_names')" :value="$values['conduct']" :help="__('staff_certificates.help.conduct')" />
    @endif
    <x-form.text name="signer_name" :label="__('staff_certificates.fields.signer_name')" :value="$values['signer_name']" maxlength="100" :help="__('staff_certificates.help.signer')" />
    <x-form.text name="signer_post" :label="__('staff_certificates.fields.signer_post')" :value="$values['signer_post']" maxlength="80" />
</div>
