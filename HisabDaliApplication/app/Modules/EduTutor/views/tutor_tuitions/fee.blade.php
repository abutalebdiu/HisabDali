{{-- M75.02 Another fee from a month on, for the place and for who pays his own. Written by hand (batch 44). Needs $place, $here, $fee, $own (student => sum or null), $months. --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $taka = fn (?int $p) => $p === null ? null : preg_replace('/\.00$/', '', Money::toTaka($p)); $typed = is_array(old('own')) ? old('own') : []; @endphp
<x-layouts.panel :title="__('tutor_tuitions.steps.fee')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.tutor_tuitions.show', $place) }}" class="btn-link !px-0">← {{ $place->name() }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('tutor_tuitions.steps.fee') }}</h1>
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.tutor_tuitions.fee.save', $place) }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        <x-form.number name="fee" :label="__('tutor_tuitions.fields.fee')" :value="$taka($fee)" class="!text-lg" required />
        <x-form.select name="month" :label="__('tutor_tuitions.fields.month')" :value="array_key_last($months)" :options="$months" required />
        @if ($here->isNotEmpty())<details @if ($typed !== [] || array_filter($own, fn ($n) => $n !== null) !== []) open @endif><summary class="cursor-pointer font-medium">{{ __('tutor_tuitions.own') }}</summary><p class="help mt-1">{{ __('tutor_tuitions.help.own') }}</p>
            <div class="mt-2 space-y-2">@foreach ($here as $e)@php $id = (string) $e->student_id; @endphp<label class="flex items-center justify-between gap-3 text-sm"><span class="min-w-0">{{ $e->student->label() }}</span><input type="text" name="own[{{ $id }}]" value="{{ array_key_exists($id, $typed) ? (is_scalar($typed[$id]) ? $typed[$id] : '') : ($own[$id] === null ? '' : Display::number($taka($own[$id]))) }}" inputmode="decimal" autocomplete="off" class="input w-32 text-right"></label>@endforeach</div>
            @error('own.*')<p class="error" role="alert">{{ $message }}</p>@enderror</details>@endif
        <p class="help">{{ __('tutor_tuitions.help.new_fee') }}</p>
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.tutor_tuitions.show', $place) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
