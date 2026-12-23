{{-- M47.03 Take something back, folded: a reason and one button. Needs $action, $title, $help. Added by hand (batch 29). --}}
<details class="card mt-4" @if ($errors->has('why')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ $title }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-3 grid max-w-lg gap-3" novalidate>@csrf
        <p class="text-sm text-gray-600">{{ $help }}</p>
        <x-form.text name="why" :label="__('free_money.fields.why')" maxlength="200" required />
        <div><button type="submit" class="btn-danger">{{ $title }}</button></div>
    </form>
</details>
