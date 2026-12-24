{{-- M52.01 One entry of a home. Needs $voucher, $row, $accounts, $may, $simple, $photo, $budget, $next, $general. Added by hand (batch 32). --}}
@php
    use App\Modules\HomeMoney\Support\Entries;
    use App\Modules\HomeMoney\Support\EntryList;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Access\Access;
    use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('home_money.'.$k, $v);
    $kind = $voucher->voucher_type;
    $money = $voucher->lines->firstWhere('line_kind', 'payment');
    $charge = $voucher->chargesPaisa();
    $isEntry = in_array($kind, Entries::KINDS, true);
    $home = $isEntry ? route('panel.home_money.'.$kind.'s', ['month' => $voucher->voucher_date->format('Y-m')]) : route('panel.home_money.index');
@endphp
<x-layouts.panel :title="$row['title']">
    <a href="{{ $home }}" class="btn-link !px-0 text-sm">← {{ $isEntry ? $w('titles.'.$kind) : $w('title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $row['title'] }}</h1>
    @if ($voucher->isReversed())
        <p class="alert-error">{{ $w('show.gone') }} @if ($next)<a href="{{ route('panel.home_money.show', $next) }}" class="font-medium underline">{{ $w('show.new_one') }}</a>@endif</p>
    @endif
    <section class="card mb-4 max-w-2xl">
        <p class="text-3xl font-semibold {{ $row['side'] === 'in' ? 'text-emerald-700' : '' }}">{{ Money::show($row['paisa']) }}</p>
        <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[10rem_1fr]">
            <dt class="text-gray-500">{{ $w('fields.day') }}</dt><dd>{{ EntryList::dayLabel($voucher->voucher_date->format('Y-m-d')) }}</dd>
            <dt class="text-gray-500">{{ $w($isEntry ? 'fields.account.'.$kind : 'show.moved') }}</dt><dd>{{ $row['place'] }}</dd>
            @if ($charge > 0)<dt class="text-gray-500">{{ $w('show.charge') }}</dt><dd>{{ Money::show($charge) }}</dd>@endif
            @if ($voucher->notes)<dt class="text-gray-500">{{ $w('cols.words') }}</dt><dd class="break-words">{{ $voucher->notes }}</dd>@endif
            <dt class="text-gray-500">{{ $w('show.by') }}</dt><dd>{{ $voucher->creator?->name ?? '' }}</dd>
        </dl>
        @if ($isEntry && $voucher->lines->where('line_kind', 'account')->count() > 1)
            <ul class="mt-3 divide-y divide-gray-100 border-t border-gray-100 text-sm">
                @foreach ($voucher->lines->where('line_kind', 'account') as $l)<li class="flex justify-between gap-3 py-2"><span class="min-w-0 break-words">{{ $accounts[(string) $l->account_id]?->label() }}@if ($l->description)<span class="block text-xs text-gray-500">{{ $l->description }}</span>@endif</span><span class="shrink-0">{{ Money::show((int) $l->amount_paisa) }}</span></li>@endforeach
            </ul>
        @endif
        @if ($photo)<p class="mt-3"><a href="{{ route('panel.home_money.photo', $voucher) }}" target="_blank" rel="noopener"><img src="{{ route('panel.home_money.photo', $voucher) }}" alt="{{ $w('form.photo') }}" class="max-h-72 rounded-lg border border-gray-200" loading="lazy"></a></p>@endif
        @foreach ($budget as $line)<p @class(['mt-3 text-sm', 'text-amber-800 font-medium' => $line['bad'], 'text-gray-600' => ! $line['bad']])>{{ $line['text'] }}</p>@endforeach
    </section>

    <div class="mb-4 flex flex-wrap gap-2">
        @if ($may && $simple)<a href="{{ route('panel.home_money.edit', $voucher) }}" class="btn-primary">{{ $w('show.edit') }}</a>@endif
        @if ($simple && Access::allows('home.personal.money.record'))<a href="{{ route('panel.home_money.create', ['kind' => $kind, 'copy' => $voucher->getKey()]) }}" class="btn-secondary">{{ $w('show.again') }}</a>@endif
        @if (! $simple && $general)<a href="{{ route('panel.vouchers.show', $voucher) }}" class="btn-secondary">{{ $w('show.general') }}</a>@endif
    </div>

    @if ($may)
        <details class="card max-w-2xl" @if ($errors->has('why') || $errors->has('why_words') || $errors->has('amount')) open @endif>
            <summary class="cursor-pointer font-medium text-red-700">{{ $w('undo.title') }}</summary>
            <form method="POST" action="{{ route('panel.home_money.undo', $voucher) }}" class="mt-3 space-y-3" novalidate>@csrf
                <fieldset>
                    <legend class="label">{{ $w('undo.why') }}</legend>
                    <div class="space-y-2 text-sm">@foreach (Entries::REASONS as $r)<label class="flex items-center gap-2"><input type="radio" name="why" value="{{ $r }}" @checked(old('why', 'wrong') === $r) class="accent-emerald-600"> {{ $w('undo.reasons.'.$r) }}</label>@endforeach</div>
                    @error('why')<p class="error">{{ $message }}</p>@enderror
                </fieldset>
                <x-form.text name="why_words" :label="$w('undo.words')" maxlength="150" />
                <p class="help">{{ $w('undo.help') }}</p>
                <button type="submit" class="btn-danger">{{ $w('undo.do') }}</button>
            </form>
        </details>
    @elseif ($voucher->isPosted() && Access::allows('home.personal.money.record'))
        <p class="help">{{ $w('show.not_yours') }}</p>
    @endif
</x-layouts.panel>
