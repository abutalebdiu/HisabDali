{{-- M47.02 Take something back, folded: a reason and one button. Needs $action, $title, $help, $id; $yes (words of a tick box keep_money) on wish. Added by hand (batch 29). --}}
<details class="card mt-4" @if ($errors->hasAny(['why', 'reason', 'keep_money'])) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ $title }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-3 grid max-w-lg gap-3" novalidate>@csrf
        <p class="text-sm text-gray-600">{{ $help }}</p>
        @isset($yes)<label class="flex items-start gap-2 text-sm"><input type="checkbox" name="keep_money" value="1" class="mt-1 size-4" @checked(old('keep_money'))>{{ $yes }}</label>@error('keep_money')<p class="error" role="alert">{{ $message }}</p>@enderror @endisset
        <x-form.text name="why" :id="$id" :label="__('free_invoices.fields.why')" maxlength="200" required />
        @error('reason')<p class="error" role="alert">{{ $message }}</p>@enderror
        <div><button type="submit" class="btn-danger">{{ $title }}</button></div>
    </form>
</details>
