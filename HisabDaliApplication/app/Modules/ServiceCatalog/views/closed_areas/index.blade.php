{{-- M81.03 Where booking of services is shut (/admin/service_closed_areas). Needs $areas, $kinds. Added by hand (batch 22). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.service.update'); $w = __('service_catalog.areas.fields'); @endphp
<x-layouts.admin :title="__('service_catalog.areas.title')">
    @include('service_catalog::partials.admin_nav', ['active' => 'areas'])
    <h1 class="text-xl font-semibold">{{ __('service_catalog.areas.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('service_catalog.areas.intro') }}</p>

    @if ($may)
        <form method="POST" action="{{ route('admin.service_closed_areas.store') }}" class="card mb-6 max-w-3xl" novalidate>
            @csrf
            <h2 class="font-semibold">{{ __('service_catalog.areas.add') }}</h2>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="district" class="label">{{ $w['district'] }} <span class="text-red-600">*</span></label>
                    @include('site.partials.location-select', ['id' => 'district', 'selected' => old('district'), 'required' => true, 'placeholder' => __('market.post.choose'), 'class' => 'input'.($errors->has('district') ? ' input-error' : '')])
                    @error('district')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="upazila" class="label">{{ $w['upazila'] }}</label>
                    @include('site.partials.upazila-select', ['id' => 'upazila', 'districtId' => 'district', 'selected' => old('upazila'), 'class' => 'input'.($errors->has('upazila') ? ' input-error' : '')])
                    <p class="help">{{ __('service_catalog.areas.upazila_help') }}</p>
                    @error('upazila')<p class="error">{{ $message }}</p>@enderror
                </div>
                <x-form.select name="service_category_id" :label="$w['service_category_id']" :options="$kinds" :help="__('service_catalog.areas.kind_help')" />
                <x-form.text name="reason" :label="$w['reason']" required maxlength="250" :help="__('service_catalog.areas.reason_help')" />
            </div>
            <button type="submit" class="btn-primary mt-4">{{ __('service_catalog.areas.shut') }}</button>
        </form>
    @endif

    @if ($areas->isEmpty())
        <p class="card text-gray-600">{{ __('service_catalog.areas.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('service_catalog.areas.place') }}</th><th>{{ $w['service_category_id'] }}</th><th>{{ $w['reason'] }}</th><th>{{ __('service_catalog.areas.by') }}</th><th class="text-right">{{ __('ui.actions') }}</th></tr></thead>
                <tbody>
                    @foreach ($areas as $area)
                        <tr>
                            <td>{{ $area->placeLabel() }}</td>
                            <td>{{ $area->category?->label() ?? __('service_catalog.all_kinds') }}</td>
                            <td>{{ $area->reason }}</td>
                            <td class="text-sm">{{ $area->by?->name ?? '—' }}<span class="block text-xs text-gray-500">{{ Display::date($area->created_at?->timezone('Asia/Dhaka')) }}</span></td>
                            <td class="text-right">
                                @if ($may)<form method="POST" action="{{ route('admin.service_closed_areas.destroy', $area) }}">@csrf @method('DELETE')<button type="submit" class="btn-secondary whitespace-nowrap">{{ __('service_catalog.areas.open') }}</button></form>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $areas->links() }}</div>
    @endif
</x-layouts.admin>
