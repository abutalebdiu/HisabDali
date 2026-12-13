{{--
    M13.06 Period chips and the custom range (FR-M13.06-09); keeps the other
    filters of the page in hidden fields. Variables: $action, $period,
    $presets, $keep (name => value). Added by hand.
--}}
<form method="GET" action="{{ $action }}" class="mb-4">
    @foreach (array_filter($keep ?? [], fn ($v) => $v !== null && $v !== '') as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <div class="flex gap-2 overflow-x-auto pb-1" role="group" aria-label="{{ __('profit_loss.period') }}">
        @foreach ($presets as $p)
            @if ($p !== 'custom')
                <button type="submit" name="period" value="{{ $p }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $period['preset'] === $p, 'border-gray-200 text-gray-700 hover:border-gray-300' => $period['preset'] !== $p])>{{ __('profit_loss.presets.'.$p) }}</button>
            @endif
        @endforeach
    </div>
    @if (in_array('custom', $presets, true))
        <div class="mt-2 flex flex-wrap items-end gap-2">
            <div>
                <label for="pl_from" class="label">{{ __('profit_loss.from') }}</label>
                <input type="date" id="pl_from" name="from" value="{{ $period['from'] }}" class="input">
            </div>
            <div>
                <label for="pl_to" class="label">{{ __('profit_loss.to') }}</label>
                <input type="date" id="pl_to" name="to" value="{{ $period['to'] }}" class="input">
            </div>
            <button type="submit" name="period" value="custom" class="btn-secondary">{{ __('profit_loss.presets.custom') }}</button>
        </div>
    @endif
</form>

@if ($period['error'])
    <p class="card text-red-700 mb-4" role="alert">{{ __('profit_loss.msg.'.$period['error'], ['years' => \App\Support\Display::number(\App\Modules\ProfitLoss\Support\ProfitSettings::get('max_years'))]) }}</p>
@endif
