{{-- M48.05 Money from one fund to another (/panel/funds/move). Needs what FundMoveController::create() gives. Added by hand (batch 30). --}}
@php
    use App\Modules\Funds\Support\Funds; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $show = fn (string $id, string $name) => $name.' ('.Money::signed($money[$id] ?? 0).')';
    $from = old('from_fund', $from ?? ''); $to = old('to_fund', $to ?? '');
@endphp
<x-layouts.panel :title="Funds::say('nav.move')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ Funds::say('nav.move') }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ Funds::say('move.intro') }}</p>
    @include('funds::partials.nav', ['at' => 'move'])
    @if ($funds->isEmpty())<p class="card text-gray-600">{{ Funds::say('move.none') }} <a href="{{ route('panel.funds.create') }}" class="underline">{{ Funds::say('new') }}</a></p>
    @else
        <form method="POST" action="{{ route('panel.funds.move.store') }}" class="card mb-4 max-w-2xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
            @foreach (['form', 'form_key'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['from_fund' => $from, 'to_fund' => $to] as $field => $picked)
                    <div><label for="{{ $field }}" class="label">{{ Funds::say('fields.'.$field) }}</label>
                        <select id="{{ $field }}" name="{{ $field }}" class="input"><option value="">{{ $show('', Funds::say('general')) }}</option>
                            @foreach ($funds as $f)<option value="{{ $f->getKey() }}" @selected($picked === (string) $f->getKey()) @disabled($field === 'from_fund' && $f->closed)>{{ $show((string) $f->getKey(), $f->name) }}@if ($field === 'from_fund' && $f->closed): {{ Funds::say('is_closed_short') }}@endif</option>@endforeach</select>
                        @error($field)<p class="error" role="alert">{{ $message }}</p>@enderror</div>
                @endforeach
                <x-form.number name="amount" :label="Funds::say('fields.amount')" class="text-lg" required />
                <x-form.date name="day" :label="Funds::say('fields.day')" :value="$today" :max="$today" required />
            </div>
            <x-form.text name="why" :label="Funds::say('fields.why')" maxlength="200" :help="Funds::say('move.why_help')" required />
            <button type="submit" class="btn-primary w-full sm:w-auto">{{ Funds::say('move.button') }}</button>
        </form>
    @endif
    @if ($last->isNotEmpty())<section class="card max-w-3xl !p-0"><h2 class="px-4 pt-4 font-semibold">{{ Funds::say('move.last') }}</h2>@error('undo')<p class="error px-4" role="alert">{{ $message }}</p>@enderror
        <ul class="mt-2 divide-y divide-gray-100">@foreach ($last as $v)<li class="px-4 py-3 text-sm"><div @class(['flex justify-between gap-3', 'text-gray-500' => $v->isReversed()])><span><span class="block font-medium">{{ Funds::say('mark.moved', ['from' => $names[$v->metaValue('from_fund') ?? ''] ?? '', 'to' => $names[$v->metaValue('to_fund') ?? ''] ?? '']) }}</span><span class="block">{{ $v->notes }}</span><span class="block text-xs text-gray-600">{{ Display::date($v->voucher_date) }} · {{ Display::digits($v->number) }}@if ($v->isReversed()) · {{ Funds::say('taken_back') }}@endif</span></span><span @class(['shrink-0 font-semibold tabular-nums', 'line-through' => $v->isReversed()])>{{ Money::show((int) $v->total_paisa) }}</span></div>
            @if ($v->isPosted())<details class="mt-1"><summary class="cursor-pointer text-xs text-red-700">{{ Funds::say('move.undo') }}</summary><form method="POST" action="{{ route('panel.funds.move.undo', $v) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.text name="why" :id="'undo_'.$loop->index" :label="Funds::say('fields.undo_why')" maxlength="200" required /><button type="submit" class="btn-danger">{{ Funds::say('move.undo') }}</button></form></details>@endif</li>@endforeach</ul></section>@endif
</x-layouts.panel>
