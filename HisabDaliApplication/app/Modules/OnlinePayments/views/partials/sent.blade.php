{{-- M18.04 "The provider sent it": reference and day. Needs $action, $button, $id, $confirm. Added by hand (batch 15). --}}
<details class="mt-1">
    <summary class="cursor-pointer text-indigo-700">{{ $button }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-2 w-64 max-w-full space-y-2 text-left" novalidate>
        @csrf
        <p class="whitespace-normal text-xs text-gray-600">{{ $confirm }}</p>
        <x-form.text name="reference" :id="'reference_'.$id" :label="__('online_payment.fields.reference')" maxlength="100" required />
        <x-form.date name="sent_on" :id="'sent_on_'.$id" :label="__('online_payment.fields.sent_on')" :value="now('Asia/Dhaka')->toDateString()" required />
        <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ $button }}</button>
    </form>
</details>
