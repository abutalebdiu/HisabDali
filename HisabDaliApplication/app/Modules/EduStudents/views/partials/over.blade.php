{{-- The question after "the class is full". Added by hand (batch 43). --}}
@error('over')<p class="error" role="alert">{{ $message }}</p>@enderror
@if (session('ask') === 'over' || ($asks ?? false))<label class="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-3 text-amber-900"><input type="checkbox" name="over" value="1" class="h-5 w-5"> {{ __('edu_students.ask.over') }}</label>@endif
