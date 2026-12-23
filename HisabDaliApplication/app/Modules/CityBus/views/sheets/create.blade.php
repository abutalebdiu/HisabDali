{{-- M40.03 A new sheet: only the sums (/panel/bus_sheets/create?vehicle=&day=). Rounds and ticket books come on the draft. Needs $sheet (not saved), $key, $stoodKey, $today, $watch and what _money needs. Added by hand (batch 26). --}}
@php use App\Modules\Vehicles\Support\Vehicles; $day = $sheet->day->toDateString(); @endphp
<x-layouts.panel :title="__('city_bus.new')">
    <a href="{{ route('panel.bus_sheets.index', ['day' => $day]) }}" class="btn-link !px-0">← {{ __('city_bus.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ Vehicles::label($sheet->asset) }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('city_bus.help.quick') }}</p>
    @foreach ($watch as $words)<p class="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $words }}</p>@endforeach

    <form method="POST" action="{{ route('panel.bus_sheets.store') }}" novalidate>
        @csrf<input type="hidden" name="form" value="money"><input type="hidden" name="key" value="{{ old('form') === 'money' ? old('key') : $key }}"><input type="hidden" name="asset_id" value="{{ $sheet->asset_id }}">
        <div class="card mb-4 grid gap-3 sm:grid-cols-2">
            @include('city_bus::partials.box', ['form' => 'money', 'type' => 'date', 'name' => 'day', 'label' => __('city_bus.fields.day'), 'value' => $day, 'needed' => true, 'help' => null])
            @include('city_bus::partials.box', ['form' => 'money', 'type' => 'select', 'name' => 'shift', 'label' => __('city_bus.fields.shift'), 'options' => __('city_bus.shifts'), 'empty' => false, 'value' => $sheet->shift, 'needed' => true, 'help' => null])
        </div>
        @include('city_bus::sheets._money', ['needed' => false])
    </form>

    <details class="card" id="stood" @if (old('form') === 'stood') open @endif>
        <summary class="cursor-pointer font-medium">{{ __('city_bus.parts.stood') }}</summary>
        <form method="POST" action="{{ route('panel.bus_sheets.stood') }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>
            @csrf<input type="hidden" name="form" value="stood"><input type="hidden" name="key" value="{{ old('form') === 'stood' ? old('key') : $stoodKey }}"><input type="hidden" name="asset_id" value="{{ $sheet->asset_id }}">
            @include('city_bus::partials.box', ['form' => 'stood', 'type' => 'date', 'name' => 'day', 'label' => __('city_bus.fields.day'), 'value' => $day, 'needed' => true, 'help' => null])
            @include('city_bus::partials.box', ['form' => 'stood', 'type' => 'select', 'name' => 'shift', 'label' => __('city_bus.fields.shift'), 'options' => __('city_bus.shifts'), 'empty' => false, 'value' => $sheet->shift, 'needed' => true, 'help' => null])
            @include('city_bus::partials.box', ['form' => 'stood', 'type' => 'select', 'name' => 'stood_reason', 'label' => __('city_bus.fields.stood_reason'), 'options' => __('city_bus.reasons'), 'empty' => '', 'value' => null, 'needed' => true, 'help' => null])
            @include('city_bus::partials.box', ['form' => 'stood', 'name' => 'stood_note', 'label' => __('city_bus.fields.stood_note'), 'type' => 'text', 'value' => null, 'needed' => false, 'max' => 300, 'help' => null])
            <div class="sm:col-span-2"><button type="submit" class="btn-secondary">{{ __('city_bus.actions.stood') }}</button></div>
        </form>
    </details>
</x-layouts.panel>
