{{-- M19.07 Where the money goes in the seller's books. Needs $accounts, $categories, $came (taka or null), $withFees. Added by hand (batch 17). --}}
<x-form.select name="account_id" :label="__('agent_money.fields.account_id')" :value="array_key_first($accounts)" :options="$accounts" required />
<x-form.number name="came" :label="__('agent_money.fields.came')" :value="$came" required />
@if ($withFees)<x-form.select name="fee_category_id" :label="__('agent_money.fields.fee_category_id')" :options="$categories" />@endif
<x-form.text name="reason" :label="__('agent_money.fields.reason')" maxlength="200" />
