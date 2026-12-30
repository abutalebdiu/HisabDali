{{-- M03.05 Files of places that were brought in (batch 50, by hand). --}}
@php use App\Support\Display; @endphp
<x-layouts.admin :title="__('location_imports.title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('location_imports.title') }}</h1>
        <a href="{{ route('admin.location_imports.create') }}" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('location_imports.new') }}</a>
    </div>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('location_imports.intro') }}</p>

    @if ($imports->isEmpty())
        <p class="card text-gray-600">{{ __('location_imports.none') }}</p>
    @else
        <div class="space-y-2">
            @foreach ($imports as $import)
                <a href="{{ route('admin.location_imports.show', $import->getKey()) }}" class="card !p-4 block">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-medium text-gray-900 break-words">{{ $import->levelLabel() }} · {{ $import->file_name }}</p>
                            <p class="text-xs text-gray-500 mt-0.5">{{ __('location_imports.sources.'.$import->source) }}: {{ $import->source_note }}</p>
                            <p class="text-xs text-gray-500 mt-0.5">{{ Display::date($import->created_at->timezone('Asia/Dhaka')) }} · {{ $import->uploader?->name ?? __($import->file_path === null && $import->files_deleted_at === null ? 'location_imports.by_seeder' : 'location_imports.on_server') }} · {{ Display::number($import->rows_total) }} {{ __('location_imports.fields.rows') }}</p>
                        </div>
                        @include('locations::imports._status', ['status' => $import->status])
                    </div>
                </a>
            @endforeach
        </div>
        <div class="mt-4">{{ $imports->links() }}</div>
    @endif
</x-layouts.admin>
