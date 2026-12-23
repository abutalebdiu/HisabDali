{{-- M45.03 One worker on the sheet: absent, full or half; rate and overtime folded. Needs $w, $id, $mark, $overtime, $rates, $mayRate, $note. Added by hand (batch 28). --}}
@php
    use App\Modules\ConLabour\Support\ConLabourSettings; use App\Modules\Ledger\Support\Money;
    $mark = old("people.$id.mark", $mark); $perHour = $rates['overtime'] ?? null; $bad = collect($errors->keys())->contains(fn (string $k) => str_starts_with($k, "people.$id."));
@endphp
<li class="px-4 py-3" data-person data-rate="{{ (int) $w->daily_rate_paisa }}" data-hour="{{ (int) $perHour }}">
    <div class="flex items-start justify-between gap-2">
        <p class="min-w-0"><span class="block font-medium">{{ $w->name() }}</span><span class="text-xs text-gray-600">{{ ConLabourSettings::tradeLabel($w->skill) }} · {{ $w->daily_rate_paisa ? __('con_labour.per_day', ['sum' => Money::show((int) $w->daily_rate_paisa)]) : __('con_labour.no_rate') }}@if ($note) · <span class="text-amber-700">{{ $note }}</span>@endif</span></p>
        <span class="shrink-0 text-sm font-semibold tabular-nums text-gray-700" data-sum></span>
    </div>
    <div class="mt-2 grid grid-cols-3 gap-1.5" role="radiogroup" aria-label="{{ __('con_labour.fields.mark') }}: {{ $w->name() }}">
        @foreach (['absent', 'full', 'half'] as $key)
            <label class="cursor-pointer"><input type="radio" name="people[{{ $id }}][mark]" value="{{ $key }}" class="peer sr-only" @checked($mark === $key)>
                <span @class(['block rounded-lg border-2 border-gray-200 px-1 py-2.5 text-center text-sm peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-500', 'peer-checked:border-gray-500 peer-checked:bg-gray-100' => $key === 'absent', 'peer-checked:border-emerald-600 peer-checked:bg-emerald-50 peer-checked:font-semibold' => $key !== 'absent'])>{{ __('con_labour.marks.'.$key) }}</span></label>
        @endforeach
    </div>
    <details class="mt-1" @if ($bad || filled(old("people.$id.overtime", $overtime)) || ($mayRate && ! $w->daily_rate_paisa && $mark !== 'absent')) open @endif>
        <summary class="cursor-pointer py-1 text-sm text-gray-600">{{ __('con_labour.sheet.more') }}</summary>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
            <x-form.number :name="'people['.$id.'][overtime]'" :label="__('con_labour.fields.overtime')" :value="$overtime" />
            @if ($mayRate)
                <x-form.number :name="'people['.$id.'][overtime_rate]'" :label="__('con_labour.fields.overtime_rate')" :value="$perHour ? Money::toTaka($perHour) : null" />
                <x-form.number :name="'people['.$id.'][rate]'" :label="__('con_labour.fields.rate')" :value="$w->daily_rate_paisa ? Money::toTaka((int) $w->daily_rate_paisa) : null" />
            @endif
        </div>
    </details>
    @if (! $mayRate) @foreach (['rate', 'overtime_rate'] as $field) @error("people.$id.$field")<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach @endif
</li>
