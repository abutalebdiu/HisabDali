{{--
    M31.07 Form preview (admin PG-D13). Added by hand (batch 8).
    The type fields of one type as the panel draws them (<x-forms::fields>),
    and the schema JSON the app receives. Nothing here is saved.
--}}
@php
    use App\Support\Display;
@endphp

<x-layouts.admin :title="__('forms.preview.title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('forms.preview.title') }}</h1>
        @if (Route::has('admin.entity_types.index'))
            <a href="{{ route('admin.entity_types.index', ['entity' => $entity]) }}" class="btn-secondary">@include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4']) {{ __('forms.preview.back') }}</a>
        @endif
    </div>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('forms.preview.intro') }}</p>

    <form method="GET" action="{{ route('admin.forms.preview') }}" class="card grid gap-4 sm:grid-cols-4 items-end mb-4">
        <x-form.select name="entity" :label="__('forms.preview.entity')" :value="$entity"
                       :options="collect(\App\Models\EntityType::ENTITIES)->mapWithKeys(fn ($e) => [$e => __('entity_types.options.entity.'.$e)])->all()" />
        <x-form.select name="type" :label="__('forms.preview.type')" :value="$type"
                       :options="$types->mapWithKeys(fn ($t) => [$t->type_key => $t->label()])->all()" :help="__('forms.preview.only_all_types')" />
        <x-form.select name="business_type" :label="__('forms.preview.business_type')" :value="$businessType"
                       :options="$businessTypes" :help="__('forms.preview.all_business_types')" />
        <div>
            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700 w-full sm:w-auto min-h-12">{{ __('forms.preview.show') }}</button>
        </div>
    </form>

    @if ($schema === null)
        <p class="card text-gray-600">{{ __('forms.preview.not_found') }}</p>
    @else
        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card">
                <div class="flex flex-wrap items-baseline justify-between gap-2 mb-3">
                    <h2 class="font-semibold">{{ __('forms.preview.form') }}@if ($schema['type']) · {{ $schema['type']['name'] }}@endif</h2>
                    <p class="text-xs text-gray-500">
                        {{ __('forms.preview.fields_count', ['count' => Display::number(count($schema['fields']))]) }}
                        · {{ __('forms.preview.version', ['version' => Display::number($schema['fields_version'])]) }}
                    </p>
                </div>

                @if ($schema['fields'] === [])
                    <p class="text-sm text-gray-600">{{ __('forms.preview.no_fields') }}</p>
                @else
                    {{-- Not a real form: nothing is sent anywhere. --}}
                    <form onsubmit="return false" class="grid gap-4 sm:grid-cols-2" novalidate>
                        <x-forms::fields :schema="$schema" :definitions="$definitions" name="preview" />
                    </form>
                @endif
            </section>

            <section class="card min-w-0">
                <details>
                    <summary class="cursor-pointer font-semibold min-h-12 flex items-center">{{ __('forms.preview.schema') }}</summary>
                    <pre class="mt-2 max-h-[32rem] overflow-auto rounded-lg bg-gray-900 p-3 text-xs text-gray-100">{{ json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                </details>
            </section>
        </div>
    @endif
</x-layouts.admin>
