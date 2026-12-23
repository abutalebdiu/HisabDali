{{-- M37.06 Write an accident or a fine. Needs what _form needs, $formKey, $most (pictures). Added by hand (batch 24). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('vehicle_incidents.new')">
    <a href="{{ route('panel.vehicle_incidents.index') }}" class="btn-link !px-0">← {{ __('vehicle_incidents.back') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('vehicle_incidents.new') }}</h1>
    <form method="POST" action="{{ route('panel.vehicle_incidents.store') }}" enctype="multipart/form-data" class="max-w-4xl" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @include('vehicle_incidents::incidents._form')
        <section class="card mb-4" aria-labelledby="part-pictures">
            <h2 id="part-pictures" class="font-semibold"><label for="photos">{{ __('vehicle_incidents.parts.pictures') }}</label></h2>
            <p class="help">{{ __('vehicle_incidents.photo.help', ['max' => Display::number($most)]) }}</p>
            <input type="file" id="photos" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" class="input mt-2">
            @foreach ($errors->get('photos') + $errors->get('photos.*') as $lines)@foreach ((array) $lines as $line)<p class="error">{{ $line }}</p>@endforeach @endforeach
        </section>
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('vehicle_incidents.actions.save') }}</button><a href="{{ route('panel.vehicle_incidents.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
