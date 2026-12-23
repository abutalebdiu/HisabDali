{{--
    M23.07 Set the budget of a month (/panel/budgets/edit). One form for the whole month: a box for everything and one for each heading, what it
    cost lately beside it, and a button that takes that over; every button keeps what was typed. Works without a script. Added by hand (batch 23).
    Needs $month, $asset, $assets, $choices, $rows, $headings, $lines, $found (Suggestions::for), $copy, $home, $query.
--}}
@php
    use App\Modules\Budgets\Support\Months;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;

    $box = fn (string $key) => old('amounts.'.$key, isset($lines[$key]) ? Display::number(preg_replace('/\.00$/', '', Money::toTaka($lines[$key]))) : '');
    $boxes = [['whole', __('budgets.all'), $found['whole']], ...array_map(fn (array $h) => [$h['id'], $headings->name($h['id']), $found['rows'][$h['id']] ?? ['last' => 0, 'average' => 0]], array_values($rows))];
    $behind = $found['months'];
    $lastLabel = Months::label(end($behind));
    $any = $found['whole']['average'] > 0;
@endphp
<x-layouts.panel :title="__('budgets.edit_title')">
    <a href="{{ route('panel.budgets.index', $query) }}" class="btn-link !px-0 text-sm">← {{ __('budgets.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('budgets.edit_title') }}: {{ Months::label($month) }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __($home ? 'budgets.edit_intro_home' : 'budgets.edit_intro') }}</p>

    <form method="GET" action="{{ route('panel.budgets.edit') }}" class="card mb-4 flex flex-wrap items-end gap-3">
        <div>
            <label for="pick_month" class="label">{{ __('budgets.month') }}</label>
            <select id="pick_month" name="month" class="input">@foreach ($choices as $key => $label)<option value="{{ $key }}" @selected($key === $month)>{{ $label }}</option>@endforeach</select>
        </div>
        @if ($assets !== [])
            <div class="min-w-0">
                <label for="pick_asset" class="label">{{ __('budgets.for') }}</label>
                <select id="pick_asset" name="asset" class="input"><option value="">{{ __('budgets.whole_business.'.($home ? 'home' : 'business')) }}</option>@foreach ($assets as $key => $label)<option value="{{ $key }}" @selected($key === (string) $asset?->getKey())>{{ $label }}</option>@endforeach</select>
            </div>
        @endif
        <button type="submit" class="btn-secondary">{{ __('budgets.open') }}</button>
    </form>

    @if ($asset)<p class="mb-3 text-sm text-gray-600">{{ __('budgets.only_asset', ['asset' => $asset->label()]) }}</p>@endif

    <form method="POST" action="{{ route('panel.budgets.save') }}" novalidate>
        @csrf @method('PUT')
        {{-- Enter in a box saves; without this the first button of the page would be pressed. --}}
        <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">{{ __('ui.save') }}</button>
        @foreach ($query as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
        @if ($errors->any())<p class="card mb-3 !border-rose-300 bg-rose-50 text-sm text-rose-800" role="alert">{{ $errors->first('amounts') ?: ($errors->first('month') ?: ($errors->first('asset') ?: __('ui.form_has_errors'))) }}</p>@endif

        @if ($copy || $any)
            <div class="mb-3 flex flex-wrap gap-2">
                @if ($copy)<button type="submit" name="fill" value="copy" class="btn-secondary">{{ __('budgets.copy', ['month' => Months::label(Months::add($month, -1))]) }}</button>@endif
                @if ($any)<button type="submit" name="fill" value="average" class="btn-secondary">{{ __('budgets.take_all') }}</button>@endif
            </div>
            <p class="mb-3 text-xs text-gray-500">{{ __('budgets.fill_help') }}</p>
        @endif

        <ul class="grid gap-3 sm:grid-cols-2">
            @foreach ($boxes as [$key, $name, $was])
                <li @class(['card', 'sm:col-span-2 !border-emerald-300' => $key === 'whole'])>
                    <label for="amount_{{ $key }}" class="label">{{ $name }}</label>
                    <input type="text" inputmode="decimal" autocomplete="off" id="amount_{{ $key }}" name="amounts[{{ $key }}]" value="{{ $box($key) }}" placeholder="{{ __('budgets.no_budget') }}" @class(['input', 'input-error' => $errors->has('amounts.'.$key)])>
                    @if ($errors->has('amounts.'.$key))<p class="error">{{ $errors->first('amounts.'.$key) }}</p>@endif
                    @if ($key === 'whole')<p class="help">{{ __('budgets.whole_help') }}</p>@endif
                    @if ($was['last'] > 0 || $was['average'] > 0)
                        <div class="mt-1 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-600">
                            <span>{{ __('budgets.was', ['month' => $lastLabel, 'last' => Money::signed($was['last']), 'count' => Display::number(count($behind)), 'average' => Money::show($was['average'])]) }}</span>
                            @if ($was['average'] > 0 && ! isset($lines[$key]))<button type="submit" name="fill" value="{{ $key }}" class="btn-secondary !px-3 !py-1" aria-label="{{ __('budgets.take_label', ['name' => $name, 'amount' => Money::show($was['average'])]) }}">{{ __('budgets.take') }}</button>@endif
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>

        <div class="sticky bottom-0 mt-4 flex flex-wrap gap-2 border-t border-gray-200 bg-white/95 py-3">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.budgets.index', $query) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
