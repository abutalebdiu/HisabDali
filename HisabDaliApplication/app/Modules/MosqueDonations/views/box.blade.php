{{-- M48.02 What a donation box held. Needs $boxes, $accounts, $funds, $friday, $values (notes), $counters, $key, $may, $last. Added by hand (batch 30). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('mosque_donations.'.$k, $v); $f = fn (string $k) => __('mosque_donations.fields.'.$k); $typed = array_filter((array) old('notes', []));
@endphp
<x-layouts.panel :title="$w('box.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mosque_donations.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('box.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ $w('box.help') }}</p>
    <form method="POST" action="{{ route('panel.mosque_donations.box.store') }}" class="card max-w-2xl space-y-5" novalidate autocomplete="off">
        @csrf <input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        @if ($boxes === [])<x-form.text name="box" :label="$f('box')" :value="$w('box.friday')" maxlength="60" required />
        @else<div><label for="box" class="label">{{ $f('box') }} <span class="text-red-600">*</span></label><select id="box" name="box" class="input">@foreach ($boxes as $name)<option value="{{ $name }}" @selected(old('box', $boxes[0]) === $name)>{{ $name }}</option>@endforeach</select>@error('box')<p class="error">{{ $message }}</p>@enderror</div>@endif
        @include('mosque_donations::partials.ask', ['name' => 'twice_yes', 'label' => $w('box.twice_yes')])
        <x-form.number name="amount" :label="$f('amount')" required class="text-xl" />
        <details @if ($typed !== [] || $errors->has('notes.*')) open @endif data-notes><summary class="cursor-pointer text-emerald-800">{{ $w('box.count_title') }}</summary>
            <p class="help">{{ $w('box.count_help') }}</p>
            <div class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-5">@foreach ($values as $value)
                <div><label for="note_{{ $value }}" class="label">{{ $w('box.note', ['sum' => '৳'.Display::number($value)]) }}</label><input type="text" inputmode="numeric" id="note_{{ $value }}" name="notes[{{ $value }}]" value="{{ Display::number(old('notes.'.$value)) }}" data-note="{{ $value }}" @class(['input', 'input-error' => $errors->has('notes.'.$value)]) autocomplete="off">@error('notes.'.$value)<p class="error">{{ $message }}</p>@enderror</div>
            @endforeach</div>
            <button type="submit" formaction="{{ route('panel.mosque_donations.box.count') }}" class="btn-secondary mt-3">{{ $w('box.count') }}</button></details>
        <fieldset><legend class="label">{{ $f('counted_by') }} <span class="text-red-600">*</span></legend>
            <div class="grid gap-3 sm:grid-cols-2">@for ($i = 0; $i < $counters; $i++)<div><label for="by_{{ $i }}" class="sr-only">{{ $w('box.person', ['n' => Display::number($i + 1)]) }}</label><input type="text" id="by_{{ $i }}" name="counted_by[]" value="{{ old('counted_by.'.$i) }}" maxlength="100" placeholder="{{ $w('box.person', ['n' => Display::number($i + 1)]) }}" @class(['input', 'input-error' => $errors->has('counted_by.'.$i) || ($i === 0 && $errors->has('counted_by'))])>@error('counted_by.'.$i)<p class="error">{{ $message }}</p>@enderror</div>@endfor</div>
            @error('counted_by')<p class="error">{{ $message }}</p>@enderror</fieldset>
        @include('mosque_donations::partials.ask', ['name' => 'one_yes', 'label' => $w('box.one_yes')])
        @include('mosque_donations::partials.money', ['day' => $friday, 'dayHelp' => $w('box.friday_help'), 'auto' => false])
        <x-form.text name="words" :label="$f('words')" maxlength="200" />
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ $w('actions.save') }}</button><a href="{{ route('panel.mosque_donations.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
    @if ($last->isNotEmpty())
        <section class="card mt-4 max-w-2xl"><h2 class="font-semibold">{{ $w('box.last') }}</h2><ul class="mt-2 space-y-1 text-sm">@foreach ($last as $d)<li class="flex justify-between gap-3"><a href="{{ route('panel.mosque_donations.show', $d) }}" class="underline">{{ Fmt::date($d->voucher->voucher_date->toDateString()) }} · {{ $d->box }}</a><span class="font-medium">{{ Money::show((int) $d->voucher->total_paisa) }}</span></li>@endforeach</ul></section>
    @endif
    @if ($may)<p class="mt-4 text-sm"><a href="{{ route('panel.mosque_donations.settings') }}" class="underline">{{ $w('box.names') }}</a></p>@endif
    <script>
        document.addEventListener('DOMContentLoaded', () => { const part = document.querySelector('[data-notes]'), sum = document.getElementById('amount'); if (! part || ! sum) return;
            const bn = '০১২৩৪৫৬৭৮৯', plain = text => text.replace(/[০-৯]/g, d => bn.indexOf(d)).replace(/\D/g, '');
            part.addEventListener('input', () => { let all = 0; part.querySelectorAll('[data-note]').forEach(box => all += Number(box.dataset.note) * Number(plain(box.value) || 0)); if (all > 0) sum.value = @json(app()->getLocale() === 'bn') ? String(all).replace(/\d/g, d => bn[d]) : String(all); }); });
    </script>
</x-layouts.panel>
