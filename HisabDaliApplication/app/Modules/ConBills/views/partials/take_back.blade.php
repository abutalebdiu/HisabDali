{{-- M45.05 Take something back, folded: a reason and one button. Needs $action, $title, $help, $id. Added by hand (batch 28). --}}
<details class="card mt-4" @if ($errors->has('why') || $errors->has('reason')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ $title }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-3 grid max-w-lg gap-3" novalidate>@csrf
        @if ($help)<p class="text-sm text-gray-600">{{ $help }}</p>@endif
        <x-form.text name="why" :id="$id" :label="__('con_bills.fields.why')" maxlength="200" required />
        @error('reason')<p class="error" role="alert">{{ $message }}</p>@enderror
        <div><button type="submit" class="btn-danger">{{ $title }}</button></div>
    </form>
</details>
