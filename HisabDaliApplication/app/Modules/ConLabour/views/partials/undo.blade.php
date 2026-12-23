{{-- M45.03 Taking something back with a reason, folded. Needs $action, $title, $help. Added by hand (batch 28). --}}
<details class="card max-w-3xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ $title }}</summary>
    <p class="mt-2 text-sm text-gray-600">{{ $help }}</p>
    <form method="POST" action="{{ $action }}" class="mt-2 space-y-3" novalidate>@csrf
        <x-form.text name="reason" :label="__('con_labour.fields.reason')" maxlength="250" required />
        <button type="submit" class="btn-danger">{{ $title }}</button>
    </form>
</details>
