{{-- M77.04 What one test takes on average. Needs $test, $have (saved lines), $items, $units, $rows. Added by hand (batch 45). --}}
<x-layouts.panel :title="$test->name">
    <a href="{{ route('panel.diag_reagents.tests') }}" class="btn-link !px-0">← {{ __('diag_reagents.nav.tests') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $test->name }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('diag_reagents.recipe_help') }}</p>
    @if ($items === [])<p class="card max-w-2xl text-gray-600">{{ __('diag_reagents.none') }}</p>
    @else<form method="POST" action="{{ route('panel.diag_reagents.tests.save', $test) }}" class="card max-w-3xl space-y-4" novalidate>@csrf @method('PUT')
        @error('rows')<p class="error">{{ $message }}</p>@enderror @include('salon_supplies::partials.rows')
        <p class="help">{{ __('diag_reagents.empty_help') }}</p><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form>@endif
</x-layouts.panel>
