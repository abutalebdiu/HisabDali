{{-- M49.05 Step 3: how the rest is shared among the members. Needs what ProfitController::way gives. Added by hand (batch 31). --}}
@php
    use App\Modules\CoopProfit\Support\ProfitPlan; use App\Modules\Ledger\Support\Money;
    $w = fn (string $k, array $v = []) => __('coop_profit.way.'.$k, $v); $way = old('way', $share->way); $by = old('shares_by', $share->shares_by);
@endphp
<x-layouts.panel :title="$w('title')">
    @include('coop_profit::partials.steps', ['at' => 'way'])
    <h2 class="text-lg font-semibold">{{ $w('title') }}</h2><p class="mb-3 text-base">{{ $sums['members'] > 0 ? $w('left', ['sum' => Money::show($sums['members'])]) : $w('nothing') }}</p>
    <form method="POST" action="{{ route('panel.coop_profit.way.store', $year['starts_on']) }}" class="max-w-2xl space-y-4" novalidate>@csrf
        <fieldset class="card space-y-1"><legend class="sr-only">{{ $w('title') }}</legend>
            @foreach (ProfitPlan::WAYS as $key)<label class="flex items-start gap-3 rounded-lg px-2 py-2 hover:bg-gray-50"><input type="radio" name="way" value="{{ $key }}" @checked($way === $key) class="mt-0.5 h-6 w-6"><span><span class="block text-base font-medium">{{ $w('ways.'.$key) }}</span><span class="text-sm text-gray-600">{{ $w('help.'.$key) }}</span></span></label>@endforeach
            @error('way')<p class="error" role="alert">{{ $message }}</p>@enderror
            <div class="max-w-xs px-2 pt-2"><x-form.number name="shares_percent" :label="$w('percent')" :value="$share->shares_bp ? rtrim(rtrim(number_format($share->shares_bp / 100, 2, '.', ''), '0'), '.') : null" :help="$w('percent_help')" /></div>
        </fieldset>
        <fieldset class="card space-y-1"><legend class="font-medium">{{ $w('shares_by') }}</legend>
            @foreach (['months', 'end'] as $key)<label class="flex items-start gap-3 rounded-lg px-2 py-2 hover:bg-gray-50"><input type="radio" name="shares_by" value="{{ $key }}" @checked($by === $key) class="mt-0.5 h-6 w-6"><span><span class="block font-medium">{{ $w($key) }}</span><span class="text-sm text-gray-600">{{ $w($key.'_help') }}</span></span></label>@endforeach
        </fieldset>
        <p class="text-sm text-gray-600">{{ $w('books') }}</p>
        <button type="submit" class="btn-primary">{{ $w('next') }}</button>
    </form>
</x-layouts.panel>
