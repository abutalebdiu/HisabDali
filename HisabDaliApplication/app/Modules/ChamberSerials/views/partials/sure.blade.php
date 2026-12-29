{{-- M76.01 Something is said first and done after a yes (field "sure"). Added by hand (batch 44). --}}
@error('sure')
    <div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm" role="alert"><p>{{ $message }}</p>
        <label class="mt-2 flex items-center gap-2 py-1 font-medium"><input type="checkbox" name="sure" value="1" class="size-5 rounded border-gray-300 text-emerald-600 focus:ring-emerald-600">{{ __('chamber_serials.sure') }}</label></div>
@enderror
