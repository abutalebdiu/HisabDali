{{-- M52.02 A first budget in two minutes. Needs $rows (BudgetWords::first), $month. Added by hand (batch 32). --}}
@php
    use App\Modules\Budgets\Support\Months;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('home_money.first_budget.'.$k, $v);
    $box = fn (?int $paisa) => $paisa === null ? '' : Display::number((string) intdiv($paisa, 100));
    $known = array_sum(array_column($rows, 'paisa'));
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('title') }}: {{ Months::label($month) }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $w($known > 0 ? 'intro' : 'intro_new') }}</p>
    <form method="POST" action="{{ route('panel.home_money.first_budget.save') }}" class="max-w-2xl" novalidate>@csrf @method('PUT')
        <input type="hidden" name="month" value="{{ $month }}">
        @error('amounts')<p class="error mb-2" role="alert">{{ $message }}</p>@enderror
        <ul class="card space-y-3">
            @foreach ($rows as $r)
                <li class="grid grid-cols-2 items-center gap-3"><label for="b_{{ $r['id'] }}" class="text-sm font-medium">{{ $r['label'] }}</label>
                    <span><input type="text" inputmode="numeric" autocomplete="off" id="b_{{ $r['id'] }}" name="amounts[{{ $r['id'] }}]" value="{{ old('amounts.'.$r['id'], $box($r['paisa'])) }}" placeholder="{{ __('budgets.no_budget') }}" @class(['input text-right', 'input-error' => $errors->has('amounts.'.$r['id'])])>@error('amounts.'.$r['id'])<span class="error">{{ $message }}</span>@enderror</span></li>
            @endforeach
            <li class="grid grid-cols-2 items-center gap-3 border-t border-gray-100 pt-3"><label for="b_whole" class="text-sm font-semibold">{{ $w('whole') }}</label>
                <span><input type="text" inputmode="numeric" autocomplete="off" id="b_whole" name="amounts[whole]" value="{{ old('amounts.whole') }}" placeholder="{{ __('budgets.no_budget') }}" @class(['input text-right', 'input-error' => $errors->has('amounts.whole')])>@error('amounts.whole')<span class="error">{{ $message }}</span>@enderror</span></li>
        </ul>
        <p class="help">{{ $w('help') }}</p>
        <div class="mt-4 flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ $w('save') }}</button><a href="{{ route('panel.budgets.edit', ['month' => $month]) }}" class="btn-secondary">{{ $w('all') }}</a></div>
    </form>
</x-layouts.panel>
