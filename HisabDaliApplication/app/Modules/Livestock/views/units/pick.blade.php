{{-- M30.02 What to add: an animal, a group or a pond. Added by hand (batch 25). --}}
<x-layouts.panel :title="__('livestock.new')">
    <a href="{{ route('panel.livestock.index') }}" class="btn-link !px-0">← {{ __('livestock.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('livestock.fields.form') }}</h1>
    <div class="grid max-w-3xl gap-3 sm:grid-cols-3">
        @foreach (\App\Modules\Livestock\Support\LivestockSettings::forms() as $form)
            <a href="{{ route('panel.livestock.create', ['form' => $form]) }}" class="card block hover:border-emerald-600"><span class="block text-lg font-semibold text-emerald-800">{{ __('livestock.forms.'.$form) }}</span><span class="mt-1 block text-sm text-gray-600">{{ __('livestock.forms_help.'.$form) }}</span></a>
        @endforeach
    </div>
</x-layouts.panel>
