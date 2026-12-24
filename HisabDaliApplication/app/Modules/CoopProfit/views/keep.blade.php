{{-- M49.05 Step 2: what is kept in funds, and what makes good earlier losses. Needs what ProfitController::keep gives. Added by hand (batch 31). --}}
@php
    use App\Modules\CoopMembers\Support\CoopSettings; use App\Modules\CoopProfit\Support\ProfitPlan; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('coop_profit.keep.'.$k, $v); $profit = $close->profit_paisa;
    // Hundredths of a percent or paisa, without zeros behind the point.
    $plain = fn (?array $r) => $r === null ? null : rtrim(rtrim(number_format($r['value'] / 100, 2, '.', ''), '0'), '.');
@endphp
<x-layouts.panel :title="$w('title')">
    @include('coop_profit::partials.steps', ['at' => 'keep'])
    <h2 class="text-lg font-semibold">{{ $w('title') }}</h2><p class="mb-3 text-base">{{ $w('of', ['sum' => Money::show($profit)]) }}</p>
    @if ($kind === null)<p class="mb-4 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('kind') }} @if ($maySet)<a href="{{ route('panel.coop_members.settings') }}" class="font-medium underline">{{ $w('kind_link') }}</a>@else{{ $w('kind_ask') }}@endif</p>
    @else
        <p class="mb-3 max-w-2xl text-sm text-gray-700">{{ $w($kind === CoopSettings::REGISTERED ? 'registered' : 'free') }}@if ($kind === CoopSettings::REGISTERED)<span class="mt-1 block text-xs text-gray-500">{{ $w('source') }}</span>@endif</p>
        <form method="POST" action="{{ route('panel.coop_profit.keep.store', $year['starts_on']) }}" class="card max-w-2xl space-y-4" novalidate>@csrf
            @foreach (array_keys(ProfitPlan::ACCOUNTS) as $part)
                @php $bp = $least[$part] ?? null; $help = implode(' ', array_filter([$bp ? $w('least', ['percent' => Display::number($bp / 100), 'sum' => Money::show(ProfitPlan::sum($profit, ['how' => 'percent', 'value' => $bp]))]) : null, in_array($part, ['bad', 'dev', 'other'], true) && ! ($part === 'bad' && $bp) ? $w($part.'_help') : null])); $how = old($part.'_how', $rule[$part]['how'] ?? 'percent'); @endphp
                <div class="grid grid-cols-[1fr_auto] items-start gap-2 border-b border-gray-100 pb-3 last:border-0"><x-form.number :name="$part" :label="__('coop_profit.parts.'.$part)" :value="$plain($rule[$part] ?? null)" :help="$help" />
                    <div class="pt-6"><select name="{{ $part }}_how" class="input" aria-label="{{ __('coop_profit.parts.'.$part) }}: {{ $w('how') }}"><option value="percent" @selected($how === 'percent')>{{ $w('percent') }}</option><option value="sum" @selected($how === 'sum')>{{ $w('sum') }}</option></select></div>
                    @if ($part === 'other')<div class="col-span-2"><x-form.text name="other_name" :label="__('coop_profit.fields.other_name')" :value="$share?->other_name" maxlength="80" /></div>@endif</div>
            @endforeach
            @if ($losses > 0)<div><x-form.number name="losses" :label="__('coop_profit.parts.losses').' ('.$w('sum').')'" :value="$plain($rule['losses'] ?? null)" :help="$w('losses', ['sum' => Money::show($losses)]).' '.($kind === CoopSettings::REGISTERED ? $w('losses_law').' ' : '').$w('losses_books')" /></div>@endif
            <button type="submit" class="btn-primary">{{ $w('next') }}</button>
        </form>
    @endif
</x-layouts.panel>
