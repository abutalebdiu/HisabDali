{{-- M48.02 The mosque's own names of its boxes. Needs $boxes, $most. Added by hand (batch 30). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('mosque_donations.settings.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mosque_donations.box') }}" class="btn-link !px-0">← {{ __('mosque_donations.box.title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <form method="POST" action="{{ route('panel.mosque_donations.settings.update') }}" class="card max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        <div><label for="boxes" class="label">{{ __('mosque_donations.fields.boxes') }}</label><textarea id="boxes" name="boxes" rows="6" maxlength="2000" placeholder="{{ $w('example') }}" @class(['input', 'input-error' => $errors->has('boxes')])>{{ old('boxes', implode("\n", $boxes)) }}</textarea><p class="help">{{ $w('help', ['n' => Display::number($most)]) }}</p>@error('boxes')<p class="error">{{ $message }}</p>@enderror</div>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form>
</x-layouts.panel>
