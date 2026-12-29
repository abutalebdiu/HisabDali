{{-- M70.03, M71.03, M72.03 Taking something back with a reason, folded. Needs $action, $title, $help, $id. Added by hand (batch 42). --}}
<details class="mt-1"><summary class="cursor-pointer text-xs text-red-700">{{ $title }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-2" novalidate>@csrf
        <p class="help">{{ $help }}</p>
        <div class="mt-1 flex flex-wrap items-end gap-2"><div class="min-w-0 flex-1"><label class="label" for="undo_{{ $id }}">{{ __('work_wages.fields.reason') }}</label><input type="text" id="undo_{{ $id }}" name="reason" class="input" maxlength="250" required></div><button type="submit" class="btn-danger">{{ $title }}</button></div>
    </form>
</details>
