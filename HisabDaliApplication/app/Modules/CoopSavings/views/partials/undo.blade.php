{{-- M49.02 Taking something back with a reason, folded. Needs $action, $title, $id; on wish $one (back to the page of the member). Added by hand (batch 30). --}}
<details class="mt-1 print:hidden"><summary class="cursor-pointer text-xs text-red-700">{{ $title }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf @if ($one ?? false)<input type="hidden" name="one" value="1">@endif
        <div class="min-w-0 flex-1"><label class="label" for="undo_{{ $id }}">{{ __('coop_savings.fields.reason') }}</label><input id="undo_{{ $id }}" name="reason" class="input" maxlength="250" required></div>
        <button type="submit" class="btn-danger">{{ $title }}</button>
    </form>
</details>
