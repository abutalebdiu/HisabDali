{{-- M63.01 On the page of a return: which pieces come back or go back. Needs $units (null or a list of SerialUnit), $lineId. If all of a line goes, nothing has to be ticked. Written by hand (batch 38). --}}
@if (! empty($units) && count($units) > 0)
    <fieldset class="col-span-full rounded-xl bg-gray-50 px-3 py-2">
        <legend class="sr-only">{{ __('serials.which') }}</legend>
        <p class="text-sm font-medium">{{ __('serials.which') }}</p>
        <p class="help !mt-0">{{ __('serials.which_help') }}</p>
        <div class="mt-1 grid gap-1 sm:grid-cols-2">
            @foreach ($units as $unit)
                <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="lines[{{ $lineId }}][serials][]" value="{{ $unit->id }}" class="size-5" @checked(in_array((string) $unit->id, array_filter((array) old('lines.'.$lineId.'.serials', []), 'is_string'), true))><span class="font-mono">{{ $unit->label() }}</span></label>
            @endforeach
        </div>
    </fieldset>
@endif
