{{-- M65.01 Money from one place to another: filling a float, giving back, cash to the bank. Writes the common transfer. Needs $options, $to, $from, $key. Written by hand (batch 39). --}}
<x-layouts.panel :title="__('mfs_floats.fill_or_back')">
    <a href="{{ route('panel.mfs_floats.index') }}" class="btn-link !px-0">← {{ __('mfs_floats.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('mfs_floats.fill_or_back') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('mfs_floats.fill.help') }}</p>
    <form method="POST" action="{{ route('panel.mfs_floats.fill.store') }}" class="card max-w-xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ $errors->has('form_key') ? $key : old('form_key', $key) }}">@error('form_key')<p class="error">{{ $message }}</p>@enderror
        <x-form.select name="from" :label="__('mfs_floats.fill.from')" :options="$options" :value="$from" required />
        <x-form.select name="to" :label="__('mfs_floats.fill.to')" :options="$options" :value="$to" required />
        <x-form.number name="amount" :label="__('mfs_floats.fill.amount')" :decimals="2" required class="!text-2xl" />
        @include('mfs_floats::partials.sure')
        <div class="flex flex-wrap items-center gap-3"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.transfers.create') }}" class="btn-link">{{ __('mfs_floats.fill.with_charge') }}</a></div>
    </form>
</x-layouts.panel>
