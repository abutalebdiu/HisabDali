{{--
    M19.01 The kind of goods of every shop category, under the admin's list of kinds.
    Needs $categories (ShopCategories::options()), $classes (class id => name) and
    $chosen (category id => class id). Added by hand (batch 14).
--}}
@php
    $mayWrite = \App\Support\Access\Access::allows('admin.delivery.update');
@endphp

<section class="mt-8" id="categories">
    <h2 class="text-lg font-semibold">{{ __('delivery_classes.categories.title') }}</h2>
    <p class="mt-1 mb-3 max-w-2xl text-sm text-gray-600">{{ __('delivery_classes.categories.help') }}</p>
    <form method="POST" action="{{ route('admin.delivery_classes.categories') }}" class="card">
        @csrf
        @method('PUT')
        @error('class.*')
            <p class="mb-3 text-sm text-rose-700">{{ $message }}</p>
        @enderror
        <div class="grid gap-x-8 sm:grid-cols-2">
            @foreach ($categories as $id => $name)
                <label class="flex items-center justify-between gap-3 border-b border-gray-100 py-2 text-sm">
                    <span class="min-w-0">{{ $name }}</span>
                    <select name="class[{{ $id }}]" class="input w-44 shrink-0" @disabled(! $mayWrite)>
                        <option value="">{{ __('delivery_classes.categories.none') }}</option>
                        @foreach ($classes as $classId => $className)
                            <option value="{{ $classId }}" @selected((string) old('class.'.$id, $chosen[$id] ?? '') === (string) $classId)>{{ $className }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
        </div>
        @if ($mayWrite)
            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700 mt-4">{{ __('ui.save') }}</button>
        @endif
    </form>
</section>
