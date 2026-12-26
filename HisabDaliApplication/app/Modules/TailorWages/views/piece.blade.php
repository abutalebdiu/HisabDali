{{-- M62.04 Who did which part of one piece (/panel/tailor_wages/pieces/{piece}). Needs $piece, $parts, $paid, $people. Added by hand (batch 38). --}}
@php use App\Modules\TailorWages\Models\TailorWageRate; $whole = in_array('whole', $paid, true); @endphp
<x-layouts.panel :title="__('tailor_wages.piece.title', ['tag' => $piece->tagText()])">
    <a href="{{ route('panel.tailor_wages.index') }}" class="btn-link !px-0">← {{ __('tailor_wages.title') }}</a>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('tailor_wages.piece.title', ['tag' => $piece->tagText()]) }}</h1>
    <p class="mb-3 text-gray-700">{{ $piece->line?->garment?->label() ?? $piece->line?->name }} · {{ __('tailor_work.at.'.$piece->step) }}@if ($piece->worker_name) · {{ $piece->worker_name }}@endif</p>
    @error('form')<p class="alert-error max-w-xl" role="alert">{{ $message }}</p>@enderror
    @if ($whole)<p class="card max-w-xl text-sm">{{ __('tailor_wages.piece.paid_whole') }}</p>
    @else
        <form method="POST" action="{{ route('panel.tailor_wages.divide', $piece) }}" class="card max-w-xl space-y-3" novalidate>@csrf
            <p class="text-sm text-gray-600">{{ __('tailor_wages.piece.help') }}</p>
            @foreach (TailorWageRate::PARTS as $part)
                <x-form.select :name="'people['.$part.']'" :label="__('tailor_wage_rates.options.part.'.$part)" :options="$people" :value="$parts[$part] ?? null" :help="in_array($part, $paid, true) ? __('tailor_wages.piece.paid') : null" />
            @endforeach
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
