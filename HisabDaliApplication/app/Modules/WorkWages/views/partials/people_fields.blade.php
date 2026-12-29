{{--
    M70.03, M71.03 "কে কে করেছেন": rows of person, step and share inside a form of somebody else; Support\Shared reads them (field "people").
    Needs $names (People::options), $steps (Works::steps), $trade. Optional: $have (WorkEntry of this paper), $rows (how many), $sums (true: also a box for an agreed sum, only for who may set wages).
    Added by hand (batch 42).
--}}
@php
    use App\Modules\WorkWages\Support\WageSettings;
    $have = collect($have ?? [])->values(); $typed = array_values(array_filter((array) old('people', request()->query('people', [])), is_array(...)));
    $was = fn (int $i, string $k) => is_scalar($typed[$i][$k] ?? null) ? (string) $typed[$i][$k] : null;
    $shown = min((int) WageSettings::get('makers_max'), max($rows ?? 2, $have->count() + 1, count($typed)));
    $ones = $have->every(fn ($e) => $have->where('step', $e->step)->count() === 1);
@endphp
@foreach (['people', 'people.*.id', 'people.*.share', 'people.*.step', 'party_id'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
@for ($i = 0; $i < $shown; $i++) @php $e = $have[$i] ?? null; @endphp
    <div @class(['grid grid-cols-2 gap-2', 'sm:grid-cols-[2fr_2fr_1fr_1fr]' => $sums ?? false, 'sm:grid-cols-[2fr_2fr_1fr]' => ! ($sums ?? false)])>
        <x-form.select :name="'people['.$i.'][id]'" :label="__('work_wages.fields.party_id')" :options="$names" :value="$was($i, 'id') ?? $e?->party_id" />
        @include('work_wages::partials.step_field', ['name' => 'people['.$i.'][step]', 'label' => __('work_wages.fields.step'), 'value' => $was($i, 'step') ?? $e?->step, 'help' => null])
        <x-form.number :name="'people['.$i.'][share]'" :label="__('work_wages.fields.share')" :decimals="0" :value="$was($i, 'share') ?? ($ones ? null : $e?->share)" />
        @if ($sums ?? false)<x-form.number :name="'people['.$i.'][sum]'" :label="__('work_wages.fields.sum')" :value="$was($i, 'sum') ?? ($e?->kind === 'job' && $e->amount_paisa !== null ? \App\Modules\Ledger\Support\Money::toTaka($e->amount_paisa) : null)" />@endif
    </div>
@endfor
