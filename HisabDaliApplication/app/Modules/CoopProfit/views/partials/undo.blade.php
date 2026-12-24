{{-- M49.05 Taking something back with a reason, folded. Needs $action, $title, $id. Added by hand (batch 31). --}}
<details class="mt-1 print:hidden" @if ($errors->has('reason') && old('undo') === $id) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ $title }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<input type="hidden" name="undo" value="{{ $id }}">
        <div class="min-w-0 flex-1"><label class="label" for="undo_{{ $id }}">{{ __('coop_profit.fields.reason') }}</label><input id="undo_{{ $id }}" name="reason" value="{{ old('undo') === $id ? old('reason') : '' }}" class="input" maxlength="250" required>@if ($errors->has('reason') && old('undo') === $id)<p class="error" role="alert">{{ $errors->first('reason') }}</p>@endif</div>
        <button type="submit" class="btn-danger">{{ $title }}</button>
    </form>
</details>
