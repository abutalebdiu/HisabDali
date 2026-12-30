{{--
    M24.10 The businesses chosen to try one module: find and add, the list with who and when, take off
    with a reason. Written by hand (batch 49): a list with two small forms, no page to edit a row.
--}}
@php
    use App\Modules\AdminBusinesses\Controllers\BusinessController;
    use App\Support\Display;
    use App\Support\Site\Locations;

    $types = BusinessController::typeOptions();
    $en = app()->getLocale() === 'en';
    $place = fn ($b) => implode(', ', array_filter([$b->upazila, Locations::district($b->district)[$en ? 'en' : 'bn'] ?? null]));
@endphp

<x-layouts.admin :title="__('modules.pilots.title').' · '.$module->key">
    <a href="{{ route('admin.modules.show', $module) }}" class="text-sm text-indigo-700 hover:underline">← {{ $module->fullLabel() }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1">{{ __('modules.pilots.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('modules.pilots.intro.'.$module->rollout) }}</p>

    @if ($module->rollout !== 'all' && ! $module->always_on)
        <section class="card mb-4">
            <form method="GET" action="{{ route('admin.modules.pilots.index', $module) }}" class="flex flex-wrap gap-2" role="search">
                <input type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="{{ __('modules.pilots.search') }}" class="input flex-1" aria-label="{{ __('modules.pilots.search') }}">
                <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
            </form>
            @if ($search !== '' && $found->isEmpty())
                <p class="mt-3 text-sm text-gray-600">{{ __('ui.no_match') }}</p>
            @endif
            @if ($found->isNotEmpty())
                <ul class="mt-3 divide-y divide-gray-100">
                    @foreach ($found as $business)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                            <div class="min-w-0">
                                <p class="font-medium text-gray-900">{{ $business->name }}</p>
                                <p class="text-xs text-gray-500">{{ $types[$business->type] ?? $business->type }} · {{ $place($business) }}</p>
                            </div>
                            @if (in_array($business->id, $there, true))
                                <span class="text-xs text-gray-500">{{ __('modules.pilots.on_list') }}</span>
                            @else
                                <form method="POST" action="{{ route('admin.modules.pilots.store', $module) }}" class="flex w-full flex-wrap gap-2 sm:w-auto">
                                    @csrf
                                    <input type="hidden" name="business" value="{{ $business->id }}">
                                    <input type="text" name="note" maxlength="250" placeholder="{{ __('modules.pilots.note') }}" aria-label="{{ __('modules.pilots.note') }}" class="input flex-1 sm:w-56">
                                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('modules.pilots.add') }}</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    <section class="card">
        <h2 class="font-semibold mb-3">{{ __('modules.pilots.list') }} ({{ Display::number($chosen->total()) }})</h2>
        @error('reason')<p class="error mb-2">{{ $message }}</p>@enderror
        @if ($chosen->isEmpty())
            <p class="text-sm text-gray-600">{{ __('modules.pilots.empty') }}</p>
        @else
            <ul class="divide-y divide-gray-100">
                @foreach ($chosen as $row)
                    <li class="py-3 text-sm">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="font-medium text-gray-900">{{ $row->business->name }}</p>
                                <p class="text-xs text-gray-500">{{ $types[$row->business->type] ?? $row->business->type }} · {{ $place($row->business) }}</p>
                                @if ($row->note)<p class="mt-1 text-gray-700">{{ $row->note }}</p>@endif
                                <p class="mt-1 text-xs text-gray-500">{{ $row->adder?->name ?? '—' }} · {{ Display::date($row->created_at) }}</p>
                            </div>
                            <span class="shrink-0 text-xs text-gray-600">{{ __('modules.pilots.'.(in_array($row->business_id, $on, true) ? 'is_on' : 'is_off')) }}</span>
                        </div>
                        <details class="mt-2">
                            <summary class="cursor-pointer text-sm text-indigo-700">{{ __('modules.pilots.remove') }}</summary>
                            <form method="POST" action="{{ route('admin.modules.pilots.destroy', [$module, $row->business_id]) }}" class="mt-2 space-y-2">
                                @csrf
                                @method('DELETE')
                                <p class="text-xs text-gray-600">{{ __('modules.pilots.'.(in_array($row->business_id, $on, true) && ! $module->reaches($row->business->district) ? 'remove_on' : 'remove_off')) }}</p>
                                <input type="text" name="reason" maxlength="250" required placeholder="{{ __('modules.fields.reason') }}" aria-label="{{ __('modules.fields.reason') }}" class="input">
                                <button type="submit" class="btn-secondary">{{ __('modules.pilots.remove') }}</button>
                            </form>
                        </details>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $chosen->links() }}</div>
        @endif
    </section>
</x-layouts.admin>
