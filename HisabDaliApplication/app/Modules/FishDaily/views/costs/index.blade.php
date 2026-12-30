{{-- M85.03 Other costs of the ponds in a time. Needs $costs, $period, $mayUndo, $least. Added by hand (batch 47). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k, array $v = []) => __('fish_daily.costs.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('help') }}</p>
    @include('fish_daily::partials.nav', ['at' => 'costs'])
    <p class="mb-4"><a href="{{ route('panel.fish_daily.costs.create') }}" class="btn-primary">{{ $w('new') }}</a></p>
    @error('reason')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
    @include('poultry_daily::partials.period', ['url' => route('panel.fish_daily.costs'), 'keep' => []])
    @if ($costs->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $w('none') }}</p>
    @else
        <p class="mb-2 text-sm">{{ $w('sum') }}: <strong>{{ Money::show((int) $costs->sum('total_paisa')) }}</strong></p>
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">
            @foreach ($costs as $v)<li class="px-4 py-3">
                <p class="flex justify-between gap-3"><strong>{{ \App\Modules\FishDaily\Support\PondCosts::said((string) data_get($v->meta, 'fish_cost.kind'), data_get($v->meta, 'fish_cost.words')) }}</strong><strong>{{ Money::show((int) $v->total_paisa) }}</strong></p>
                <p class="text-gray-600">{{ implode(' · ', array_filter([Display::date($v->voucher_date), $v->number, $v->party?->name, (int) $v->due_paisa > 0 ? $w('owed', ['sum' => Money::show((int) $v->due_paisa)]) : null])) }}</p>
                @if ($v->lines->where('line_kind', 'account')->count() > 1)<p class="text-gray-600">{{ $v->lines->where('line_kind', 'account')->map(fn ($l) => \Illuminate\Support\Str::before((string) $l->description, ':').' '.Money::show((int) $l->amount_paisa))->implode(', ') }}</p>@else<p class="text-gray-600">{{ \Illuminate\Support\Str::before((string) $v->lines->firstWhere('line_kind', 'account')?->description, ':') }}</p>@endif
                @if ($mayUndo)<details class="mt-1"><summary class="cursor-pointer text-red-700">{{ $w('undo') }}</summary><form method="POST" action="{{ route('panel.fish_daily.costs.undo', $v) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<div class="grow"><label class="label" for="reason_{{ $v->getKey() }}">{{ __('fish_daily.fields.reason') }}</label><input type="text" id="reason_{{ $v->getKey() }}" name="reason" class="input" minlength="{{ $least }}" maxlength="200"></div><button type="submit" class="btn-danger">{{ $w('undo') }}</button></form></details>@endif
            </li>@endforeach
        </ul>
    @endif
</x-layouts.panel>
