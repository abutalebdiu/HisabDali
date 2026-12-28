{{-- M65.02 "দিনের মোট লিখুন": for who writes once a day: each company's cash in and out and how many. Needs $floats, $day, $key. Written by hand (batch 39). --}}
<x-layouts.panel :title="__('mfs_entries.total.title')">
    @include('mfs_floats::partials.nav', ['at' => 'entries'])
    <a href="{{ route('panel.mfs_entries.index') }}" class="btn-link !px-0">← {{ __('mfs_entries.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('mfs_entries.total.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('mfs_entries.total.help') }}</p>
    @if ($floats->isEmpty())<p class="card">{{ __('mfs_entries.no_float') }}</p>@else
    <form method="POST" action="{{ route('panel.mfs_entries.total.store') }}" class="max-w-2xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ $errors->has('form_key') ? $key : old('form_key', $key) }}">
        @foreach (['form_key', 'rows', 'amount', 'n', 'float', 'kind'] as $field)@error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
        <x-form.date name="day" :label="__('mfs_entries.fields.day')" :value="$day" required />
        @foreach ($floats as $f)
            <fieldset class="card"><legend class="font-semibold">{{ $f->name }}</legend>
                <div class="grid grid-cols-3 gap-3">
                    @foreach (['in', 'out'] as $k)
                        <div class="col-span-2"><x-form.number :id="$k.$loop->parent->index" name="rows[{{ $f->getKey() }}][{{ $k }}]" :label="__('mfs_entries.total.'.$k)" :decimals="0" /></div>
                        <div><x-form.number :id="$k.'_n'.$loop->parent->index" name="rows[{{ $f->getKey() }}][{{ $k }}_n]" :label="__('mfs_entries.fields.n')" :decimals="0" /></div>
                    @endforeach
                </div>
            </fieldset>
        @endforeach
        @include('mfs_floats::partials.sure')
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('mfs_entries.write') }}</button>
    </form>@endif
</x-layouts.panel>
