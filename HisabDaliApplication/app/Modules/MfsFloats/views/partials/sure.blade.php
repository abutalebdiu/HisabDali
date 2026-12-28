{{-- M65 A float or the cash would be below zero: said before it is written, with a tick to write it all the same. Added by hand (batch 39). --}}
@if (session('mfs_below'))
    <div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" role="alert">
        <p>{{ session('mfs_below') }}</p>
        <label class="mt-2 flex items-center gap-2 font-medium"><input type="checkbox" name="sure" value="1" class="h-5 w-5"> {{ __('mfs_floats.sure') }}</label>
    </div>
@endif
