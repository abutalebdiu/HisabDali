{{-- M42.03 Undo the last step of a package or a card. Needs $action, $help. Added by hand (batch 26). --}}
<details class="card mb-4" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-semibold">{{ __('salon_packages.undo.title') }}</summary>
    <p class="mt-2 text-sm text-gray-600">{{ $help }}</p>
    <form method="POST" action="{{ $action }}" class="mt-3 grid gap-3" novalidate>@csrf
        <x-form.text name="reason" id="undo_reason" :label="__('salon_packages.reason')" maxlength="250" required />
        <div><button type="submit" class="btn-secondary">{{ __('salon_packages.undo.save') }}</button></div>
    </form>
</details>
