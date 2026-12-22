{{-- M19.07 How and when money changed hands. Added by hand (batch 17). --}}
<x-form.select name="way" :label="__('agent_money.fields.way')" value="cash" :options="__('agent_money.ways')" required />
<x-form.text name="reference" :label="__('agent_money.fields.reference')" :help="__('agent_money.reference_needed')" maxlength="60" />
<x-form.date name="paid_on" :label="__('agent_money.fields.paid_on')" :value="now('Asia/Dhaka')->toDateString()" required />
