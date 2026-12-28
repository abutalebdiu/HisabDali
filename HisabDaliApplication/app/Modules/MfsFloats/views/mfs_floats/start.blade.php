{{-- M65.01 "শুরু করুন": which companies, what is in each phone now, and the cash. Once. Needs $kinds. Written by hand (batch 39). --}}
<x-layouts.panel :title="__('mfs_floats.start.title')">
    <a href="{{ route('panel.mfs_floats.index') }}" class="btn-link !px-0">← {{ __('mfs_floats.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('mfs_floats.start.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('mfs_floats.start.how') }}</p>
    <form method="POST" action="{{ route('panel.mfs_floats.start.store') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf
        @error('rows')<p class="error">{{ $message }}</p>@enderror
        @foreach ($kinds as $kind => $companies)
            <fieldset class="card">
                <legend class="font-semibold">{{ __('mfs_floats.start.'.$kind) }}</legend>
                <ul class="divide-y divide-gray-100">
                    @foreach ($companies as $key => $label)
                        @php $n = 'rows.'.$kind.'-'.$key; $id = 's_'.$kind.'_'.$key; @endphp
                        <li class="grid grid-cols-2 items-end gap-3 py-3 sm:grid-cols-3">
                            <label class="col-span-2 flex min-h-11 items-center gap-3 sm:col-span-1"><input type="checkbox" name="rows[{{ $kind }}-{{ $key }}][on]" value="1" class="h-5 w-5" @checked(old($n.'.on'))> <span class="font-medium">{{ $label }}</span></label>
                            <x-form.number :id="$id" name="rows[{{ $kind }}-{{ $key }}][now]" :label="__('mfs_floats.fields.now')" :decimals="2" />
                            <x-form.number :id="$id.'_low'" name="rows[{{ $kind }}-{{ $key }}][low]" :label="__('mfs_floats.fields.low_paisa')" :decimals="2" />
                        </li>
                    @endforeach
                </ul>
            </fieldset>
        @endforeach
        <fieldset class="card"><legend class="font-semibold">{{ __('mfs_floats.drawer') }}</legend>
            <div class="grid grid-cols-2 gap-3"><x-form.number name="cash" :label="__('mfs_floats.start.cash')" :decimals="2" :help="__('mfs_floats.start.cash_help')" /><x-form.number name="cash_low" :label="__('mfs_floats.fields.low_paisa')" :decimals="2" /></div>
        </fieldset>
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('mfs_floats.start.save') }}</button>
    </form>
</x-layouts.panel>
