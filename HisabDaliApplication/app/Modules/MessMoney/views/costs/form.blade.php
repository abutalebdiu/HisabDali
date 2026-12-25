{{-- M54.03 Write or put right a cost of the mess: the bazar, or another heading. Needs $voucher (null = new), $other, $plain, $photo, $turn, $headings, $bazar, $places, $members, $old, $key, $today. Added by hand (batch 33). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MessMoney\Support\MessCosts;
    $w = fn (string $k, array $v = []) => __('mess_money.form.'.$k, $v);
    $title = $voucher !== null ? $w('edit') : $w($other ? 'other' : 'bazar');
    $head = old('head', $old['head']); $from = old('from', $old['from'] ?? array_key_first($places)); $who = old('who', $old['who']);
    $rest = array_filter($headings, fn ($h, $id) => $voucher !== null || $id !== $bazar, ARRAY_FILTER_USE_BOTH);
    $first = array_filter($rest, fn ($h) => $h['code'] === '5130' || in_array($h['code'], MessCosts::USUAL, true)); $more = array_diff_key($rest, $first);
    $tile = 'flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 p-3 text-sm';
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mess_costs.index') }}" class="btn-link !px-0">← {{ __('mess_money.costs.title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @if (! $plain)<div class="card max-w-2xl"><p>{{ $w('not_plain') }}</p>@allowed('core.ledger.expense.view')<p class="mt-2"><a class="btn-link !px-0" href="{{ route('panel.expenses.show', $voucher) }}">{{ $voucher->number }}</a></p>@endallowed</div>
    @else
        <form method="POST" action="{{ $voucher === null ? route('panel.mess_costs.store') : route('panel.mess_costs.update', $voucher) }}" enctype="multipart/form-data" class="card max-w-2xl space-y-5" novalidate>@csrf @if ($voucher !== null) @method('PUT') @endif
            <input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="kind" value="{{ $other ? 'other' : '' }}">
            @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
            <x-form.number name="sum" :label="$w('sum')" :value="$voucher === null ? null : Money::toTaka((int) $voucher->total_paisa)" required class="text-2xl" />
            @if ($voucher === null && ! $other)<input type="hidden" name="head" value="{{ $bazar }}">@error('head')<p class="error">{{ $message }}</p>@enderror
            @else
                <fieldset><legend class="label">{{ $w('head') }}</legend><div class="grid grid-cols-2 gap-2 sm:grid-cols-3">@foreach ($first as $id => $h)<label class="{{ $tile }}"><input type="radio" name="head" value="{{ $id }}" @checked($head === $id)> {{ $h['name'] }}</label>@endforeach</div>
                    @if ($more !== [])<details class="mt-2" @if (is_string($head) && isset($more[$head])) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ $w('more_heads') }}</summary><div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">@foreach ($more as $id => $h)<label class="{{ $tile }}"><input type="radio" name="head" value="{{ $id }}" @checked($head === $id)> {{ $h['name'] }}</label>@endforeach</div></details>@endif
                    @error('head')<p class="error">{{ $message }}</p>@enderror</fieldset>
            @endif
            <div><x-form.select name="who" :label="$w($other ? 'who_other' : 'who')" :value="$who" :options="$members" />@if ($turn !== null)<p class="help">{{ $w('turn', ['name' => $turn->name()]) }}</p>@endif</div>
            <fieldset><legend class="label">{{ $w('from') }}</legend><div class="flex flex-wrap gap-2">@foreach ($places as $id => $name)<label class="{{ $tile }}"><input type="radio" name="from" value="{{ $id }}" @checked($from === $id)> {{ $name }}</label>@endforeach
                <label class="{{ $tile }}"><input type="radio" name="from" value="{{ MessCosts::POCKET }}" @checked($from === MessCosts::POCKET)> {{ $w('pocket') }}</label></div><p class="help">{{ $w('pocket_help') }}</p>@error('from')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <x-form.date name="day" :label="$w('day')" :value="$old['day']" :max="$today" required />
            <x-form.text name="words" :label="$w('words')" :value="$voucher?->notes" maxlength="400" :help="$w('words_help')" />
            <div><label class="label" for="photo">{{ $w('photo') }}</label><input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="input">@if ($photo)<p class="help">{{ $w('photo_new') }} <a class="underline" href="{{ route('panel.mess_costs.photo', $voucher) }}" target="_blank" rel="noopener">{{ __('mess_money.costs.receipt') }}</a></p>@endif @error('photo')<p class="error">{{ $message }}</p>@enderror</div>
            <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ $w('save') }}</button>@if ($voucher === null)<button type="submit" name="again" value="1" class="btn-secondary">{{ $w('save_again') }}</button>@endif<a href="{{ route('panel.mess_costs.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
        </form>
        @if ($voucher !== null)@include('mess_money::partials.undo', ['to' => route('panel.mess_costs.undo', $voucher)])@endif
    @endif
</x-layouts.panel>
