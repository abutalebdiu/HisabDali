{{-- M48.02 A question of the software that needs a yes. Needs $name (the box), $label. Added by hand (batch 30). --}}
@if (session('ask') === $name || old($name))
    <div class="rounded-lg bg-amber-50 px-3 py-3 text-amber-900">@error($name)<p>{{ $message }}</p>@enderror<label class="mt-2 flex items-center gap-2 font-medium"><input type="checkbox" name="{{ $name }}" value="1" class="h-5 w-5" @checked(old($name))> {{ $label }}</label></div>
@endif
