{{-- M53.02 Write or correct a cost of the family. Needs $voucher (null = new), $rights, $old, $headings, $places, $members, $key, $today. Added by hand (batch 32). --}}
@php
    use App\Modules\Family\Support\FamilyCosts;
    use App\Modules\Ledger\Support\Money;
    $w = fn (string $k) => __('family.form.'.$k);
    $title = $voucher === null ? __('family.costs.write') : $w('edit');
    $head = is_string($said = old('head', $old['head'])) ? $said : null;
    $first = array_slice($headings, 0, 8, true);
    $more = array_slice($headings, 8, null, true);
    $from = old('from', $old['from'] ?? (array_key_first($places) ?? FamilyCosts::POCKET));
    $tile = 'flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 p-3 text-sm';
@endphp
<x-layouts.panel :title="$title">
    <h1 class="mb-4 text-xl font-semibold">{{ $title }}</h1>
    @if (! $old['plain'])
        <div class="card mb-4 max-w-2xl"><p>{{ $w('not_plain') }}</p>
            @allowed('core.ledger.expense.view')<p class="mt-2"><a class="btn-link !px-0" href="{{ route('panel.expenses.show', $voucher) }}">{{ $voucher->number }}</a></p>@endallowed
            @if ($rights->manages())<form method="POST" action="{{ route('panel.family_costs.marks.store') }}" class="mt-3">@csrf<input type="hidden" name="vouchers[]" value="{{ $voucher->id }}">@include('family::partials.whose', ['forId' => $old['for']])<button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form>@endif</div>
    @else
        <form method="POST" action="{{ $voucher === null ? route('panel.family_costs.store') : route('panel.family_costs.update', $voucher) }}" class="card max-w-2xl" novalidate>@csrf @if ($voucher !== null) @method('PUT') @endif
            <input type="hidden" name="form_key" value="{{ $key }}">
            @error('form')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
            <div class="mb-4"><x-form.number name="sum" :label="$w('sum')" :value="$voucher === null ? null : Money::toTaka((int) $voucher->total_paisa)" required class="text-2xl" /></div>
            <fieldset class="mb-4"><legend class="label">{{ $w('head') }}</legend>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">@foreach ($first as $id => $name)<label class="{{ $tile }}"><input type="radio" name="head" value="{{ $id }}" @checked($head === $id)> {{ $name }}</label>@endforeach</div>
                @if ($more !== [])<details class="mt-2" @if (isset($more[$head])) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ $w('more_heads') }}</summary><div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">@foreach ($more as $id => $name)<label class="{{ $tile }}"><input type="radio" name="head" value="{{ $id }}" @checked($head === $id)> {{ $name }}</label>@endforeach</div></details>@endif
                @error('head')<p class="error">{{ $message }}</p>@enderror</fieldset>
            @include('family::partials.whose', ['forId' => $voucher === null ? null : ($old['for'] ?? 'common')])
            <fieldset class="mb-4"><legend class="label">{{ $w('from') }}</legend>
                <div class="flex flex-wrap gap-2">@foreach ($places as $id => $name)<label class="{{ $tile }}"><input type="radio" name="from" value="{{ $id }}" @checked($from === $id)> {{ $name }}</label>@endforeach
                    <label class="{{ $tile }}"><input type="radio" name="from" value="{{ FamilyCosts::POCKET }}" @checked($from === FamilyCosts::POCKET)> {{ $w('pocket') }}</label></div>
                <p class="help">{{ $w('pocket_help') }}</p>
                @if ($members !== [])<div class="mt-2 max-w-xs"><x-form.select name="pocket_of" :label="$w('pocket_of')" :value="$old['pocket_of']" :options="$members" /></div>@endif
                @error('from')<p class="error">{{ $message }}</p>@enderror</fieldset>
            @includeIf('family_remits::partials.tick', ['tickVoucher' => $voucher])
            <div class="mb-4 grid gap-4 sm:grid-cols-2"><x-form.date name="day" :label="$w('day')" :value="$old['day']" :max="$today" required /><x-form.text name="words" :label="$w('words')" :value="$voucher?->notes" maxlength="200" /></div>
            <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ $w('save') }}</button>@if ($voucher === null)<button type="submit" name="again" value="1" class="btn-secondary">{{ $w('save_again') }}</button>@endif<a href="{{ route('panel.family_costs.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
        </form>
    @endif
    @if ($voucher !== null) @include('family::partials.undo') @endif
</x-layouts.panel>
