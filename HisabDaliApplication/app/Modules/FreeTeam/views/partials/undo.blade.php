{{-- M47.04 Taking something back with a reason, folded. Needs $action, $title, $id. Added by hand (batch 29). --}}
<details class="mt-1"><summary class="cursor-pointer text-xs text-red-700">{{ $title }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf
        <div class="min-w-0 flex-1"><label class="label" for="undo_{{ $id }}">{{ __('free_team.fields.reason') }}</label><input id="undo_{{ $id }}" name="reason" class="input" maxlength="250" required></div>
        <button type="submit" class="btn-danger">{{ $title }}</button>
    </form>
</details>
