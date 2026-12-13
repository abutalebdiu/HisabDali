{{--
    M25.07 App versions: thresholds of one platform (PG-D17), added by hand. Minimum build that
    may send entries ≤ minimum supported ≤ latest (MSG-M25.07-10), the force-update message,
    the store link and a reason. The table under the form explains what each build sees
    (BR-M25.07-01).
--}}
@php
    use App\Support\Display;
    $name = __('app_versions.options.platform.'.$platform);
@endphp

<x-layouts.admin :title="__('app_versions.thresholds_of', ['platform' => $name])">
    <a href="{{ route('admin.app_versions.index', ['show' => $platform]) }}" class="text-sm text-indigo-700 hover:underline">← {{ __('app_versions.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1">{{ __('app_versions.thresholds_of', ['platform' => $name]) }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('app_versions.thresholds_intro') }}</p>

    @if ($latest)
        <p class="mb-4 text-sm text-gray-600">{{ __('app_versions.latest_live', ['version' => $latest->version_name, 'schema' => Display::number($latest->local_schema_version)]) }} · {{ __('app_versions.build_short', ['build' => Display::number($latest->build)]) }}</p>
    @endif

    <form method="POST" action="{{ route('admin.app_versions.platform_update', $platform) }}" class="card max-w-3xl" novalidate>
        @csrf
        @method('PUT')
        <input type="hidden" name="loaded_at" value="{{ $row->updated_at?->getTimestamp() }}">

        <div class="grid gap-4 sm:grid-cols-3">
            <x-form.number name="min_push_build" :label="__('app_versions.fields.min_push_build')" :value="$row->min_push_build" required :decimals="0" :help="__('app_versions.help.min_push_build')" />
            <x-form.number name="min_supported_build" :label="__('app_versions.fields.min_supported_build')" :value="$row->min_supported_build" required :decimals="0" :help="__('app_versions.help.min_supported_build')" />
            <x-form.number name="latest_build" :label="__('app_versions.fields.latest_build')" :value="$row->latest_build" required :decimals="0" :help="__('app_versions.help.latest_build')" />
        </div>
        <div class="grid gap-4 sm:grid-cols-2 mt-4">
            <x-form.textarea name="message_bn" :label="__('app_versions.fields.message_bn')" :value="$row->message_bn" required maxlength="300" />
            <x-form.textarea name="message_en" :label="__('app_versions.fields.message_en')" :value="$row->message_en" required maxlength="300" />
            <x-form.text name="store_url" type="url" :label="__('app_versions.fields.store_url')" :value="$row->store_url" :help="__('app_versions.help.store_url')" maxlength="300" />
            <x-form.textarea name="reason" :label="__('app_versions.fields.reason')" value="" required :help="__('app_versions.help.reason')" maxlength="250" />
        </div>

        <div class="flex gap-2 mt-6">
            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>
            <a href="{{ route('admin.app_versions.index', ['show' => $platform]) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>

    <div class="card max-w-3xl mt-4">
        <h2 class="font-semibold mb-2">{{ __('app_versions.what_builds_see') }}</h2>
        <ul class="space-y-1 text-sm text-gray-700 list-disc pl-5">
            @foreach (['current', 'update_available', 'update_required', 'no_push'] as $line)
                <li>{{ __('app_versions.rules.'.$line) }}</li>
            @endforeach
        </ul>
    </div>
</x-layouts.admin>
