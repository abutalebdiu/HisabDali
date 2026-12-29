{{-- M74.01 Something is said first and done after a yes (field "same"). $yes: the words beside the box. Added by hand (batch 43). --}}
@error('same')
    <div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm" role="alert">
        <p>{{ $message }}</p>
        <label class="mt-2 flex items-center gap-2 py-1 font-medium"><input type="checkbox" name="same" value="1" class="size-5 rounded border-gray-300 text-emerald-600 focus:ring-emerald-600">{{ $yes ?? __('coaching_batches.form.yes') }}</label>
    </div>
@enderror
