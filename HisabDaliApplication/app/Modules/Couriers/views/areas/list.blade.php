{{-- M19.04 The districts of a courier, each with a page of its own, and its list as a file. Needs $courier, $rows (district => areas), $districts. Added by hand (batch 17). --}}
@php use App\Support\Display; @endphp
<section id="areas" class="card mt-6">
    <h2 class="font-semibold">{{ __('couriers.areas.title') }}</h2>
    <p class="help">{{ __('couriers.areas.intro_'.$courier->covers) }}</p>
    <div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($districts as $division => $list)
            <div>
                <h3 class="text-sm font-medium text-gray-600">{{ $division }}</h3>
                <ul class="mt-1 space-y-1 text-sm">
                    @foreach ($list as $key => $name)
                        @php $set = $rows->get($key); $whole = $set?->firstWhere('upazila', ''); @endphp
                        <li><a href="{{ route('admin.couriers.areas.edit', [$courier, $key]) }}" class="text-indigo-700 hover:underline">{{ $name }}</a>@if ($whole) <span @class(['text-xs', 'text-emerald-700' => $whole->served, 'text-rose-700' => ! $whole->served])>{{ __('couriers.areas.'.($whole->served ? 'yes' : 'no')) }}</span>@endif @if ($set) <span class="text-xs text-gray-500">({{ __('couriers.areas.count', ['count' => Display::number($set->count())]) }})</span>@endif</li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
    @allowed('admin.courier.update')
    <form method="POST" action="{{ route('admin.couriers.areas.import', $courier) }}" enctype="multipart/form-data" class="mt-6 max-w-xl space-y-2 border-t border-gray-200 pt-4">
        @csrf
        <h3 class="font-medium">{{ __('couriers.areas.import') }}</h3>
        <p class="help">{{ __('couriers.areas.import_help') }}</p>
        <label class="label" for="area_file">{{ __('couriers.areas.file') }}</label>
        <input id="area_file" type="file" name="file" accept=".csv,.xlsx" class="input" required>
        @error('file')<p class="error">{{ $message }}</p>@enderror
        <button type="submit" class="btn-secondary">{{ __('couriers.areas.upload') }}</button>
    </form>
    @endallowed
</section>
