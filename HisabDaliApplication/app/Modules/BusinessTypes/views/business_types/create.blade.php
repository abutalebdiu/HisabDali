{{--
    M31.02 A business type the code does not know (batch 49): the key once, then the same fields as a change.
    It gets a general book with the modules picked here and no pages of its own, and the page says so.
    Written by hand after the pattern of the generated create page.
--}}
<x-layouts.admin :title="__('business_types.create')">
    <a href="{{ route('admin.business_types.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('business_types.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1">{{ __('business_types.create') }}</h1>
    <p class="card mb-4 max-w-4xl text-sm text-gray-700">{{ __('business_types.made_note') }}</p>

    <form method="POST" action="{{ route('admin.business_types.store') }}" class="card max-w-4xl" novalidate>
        @csrf
        <div class="grid gap-4 sm:grid-cols-2 mb-4">
            <x-form.text name="key" :label="__('business_types.fields.key')" required maxlength="30" :help="__('business_types.help.key')" />
        </div>
        @include('business_types::business_types._form')

        <div class="flex gap-2 mt-6">
            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>
            <a href="{{ route('admin.business_types.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.admin>
