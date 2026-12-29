{{-- M75.01 Two places at one time are said first and written after a yes (field "busy"). Added by hand (batch 44). --}}
@error('busy')
    <div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm" role="alert"><p>{{ $message }}</p>
        <label class="mt-2 flex items-center gap-2 py-1 font-medium"><input type="checkbox" name="busy" value="1" class="size-5 rounded border-gray-300 text-emerald-600 focus:ring-emerald-600">{{ __('tutor_tuitions.busy_yes') }}</label></div>
@enderror
