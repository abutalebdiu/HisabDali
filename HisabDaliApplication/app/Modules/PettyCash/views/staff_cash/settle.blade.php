{{--
    M13.17 Settle a staff advance (SS). Added by hand. Rows of costs (heading, amount,
    note); the change returned or the extra paid, filled in as the difference while
    typing (SRS defaults) and checked again on the server; "পুরো হিসাব মিলেছে" asks
    for everything open to be accounted for (BR-M13.17-02). Batch 50: a receipt
    per row, or photos for the whole.
--}}
@php
    use App\Support\Display;
    use App\Modules\Ledger\Support\Money;
    $old = (array) old('lines', []);
@endphp
<x-layouts.panel :title="__('petty_cash.settle.title')">
    <a href="{{ route('panel.staff_cash.index') }}" class="btn-link !px-0">← {{ __('petty_cash.staff.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2">{{ __('petty_cash.settle.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4">{{ $advance->party?->name }} · {{ $advance->number }} · {{ Display::date($advance->voucher_date) }} · {{ $advance->notes }}</p>

    <div class="grid grid-cols-2 gap-3 mb-4 max-w-xl">
        <div class="card !p-4">
            <p class="text-xs text-gray-500">{{ __('petty_cash.advance.amount') }}</p>
            <p class="text-lg font-semibold mt-0.5">{{ Money::show((int) $advance->total_paisa) }}</p>
        </div>
        <div class="card !p-4">
            <p class="text-xs text-gray-500">{{ __('petty_cash.staff.open') }}</p>
            <p class="text-lg font-semibold mt-0.5">{{ Money::show($open) }}</p>
        </div>
    </div>

    <form method="POST" action="{{ route('panel.staff_cash.settle.store', $advance) }}" class="card space-y-4 max-w-3xl" enctype="multipart/form-data" data-settle data-open="{{ $openTaka }}">
        @csrf
        @error('fund_id')<p class="error" role="alert">{{ $message }}</p>@enderror
        <fieldset>
            <legend class="font-semibold mb-1">{{ __('petty_cash.settle.lines') }}</legend>
            <p class="text-xs text-gray-500 mb-2">{{ __('petty_cash.settle.lines_help') }}</p>
            @error('lines')<p class="text-sm text-red-700 mb-2">{{ $message }}</p>@enderror
            <div class="space-y-3" data-rows>
                @for ($i = 0; $i < $rows; $i++)
                    <div class="grid gap-3 sm:grid-cols-[2fr_1fr_2fr] border-b border-gray-100 pb-3" data-row>
                        <x-form.select :name="'lines['.$i.'][account_id]'" :label="__('petty_cash.settle.account_id')" :value="$old[$i]['account_id'] ?? null" :options="['' => __('ui.select_one')] + $headings" />
                        <x-form.number :name="'lines['.$i.'][amount]'" :label="__('petty_cash.settle.amount')" :value="$old[$i]['amount'] ?? null" data-cost />
                        <x-form.text :name="'lines['.$i.'][note]'" :label="__('petty_cash.settle.line_note')" :value="$old[$i]['note'] ?? null" maxlength="200" />
                        <div class="sm:col-span-3">
                            <label for="lines_{{ $i }}_receipt" class="label">{{ __('record_photos.field.line') }}</label>
                            <input type="file" id="lines_{{ $i }}_receipt" name="lines[{{ $i }}][receipt]" accept="image/*,application/pdf" class="block w-full text-sm">
                            @error('lines.'.$i.'.receipt')<p class="error" role="alert">{{ $message }}</p>@enderror
                        </div>
                    </div>
                @endfor
            </div>
            <button type="button" class="btn-link !px-0 mt-2" data-add-row data-max="{{ $maxRows }}">+ {{ __('petty_cash.settle.add_row') }}</button>
        </fieldset>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.number name="returned_amount" :label="__('petty_cash.settle.returned_amount')" :help="__('petty_cash.settle.returned_help')" />
            <x-form.number name="extra_paid" :label="__('petty_cash.settle.extra_paid')" :help="__('petty_cash.settle.extra_help')" />
            <x-form.select name="return_account_id" :label="__('petty_cash.settle.return_account_id')" :value="$defaultSource" :options="$sources" />
            <x-form.date name="settled_on" :label="__('petty_cash.settle.settled_on')" :value="$today" required />
        </div>
        <x-form.checkbox name="full" :label="__('petty_cash.settle.full')" :checked="old('_token') !== null ? (bool) old('full') : true" :help="__('petty_cash.settle.full_help')" />
        <x-form.text name="note" :label="__('petty_cash.settle.note')" maxlength="200" />
        @include('documents::partials.photo_field', ['type' => 'voucher', 'label' => __('record_photos.field.whole')])

        <div class="flex flex-wrap gap-2 pt-2">
            <button type="submit" class="btn-primary">{{ __('petty_cash.settle.save') }}</button>
            <a href="{{ route('panel.staff_cash.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>

    @if ($settlements->isNotEmpty())
        <section class="card mt-4 max-w-3xl" aria-labelledby="earlier">
            <h2 id="earlier" class="font-semibold mb-2">{{ __('petty_cash.settle.earlier') }}</h2>
            <ul class="divide-y divide-gray-100">
                @foreach ($settlements as $s)
                    <li class="py-2 text-sm flex justify-between gap-2">
                        <span><a href="{{ route('panel.vouchers.show', $s) }}" class="btn-link !px-0">{{ $s->number }}</a>@if (isset($photoCounts[$s->id])) · {{ __('record_photos.count', ['n' => Display::number($photoCounts[$s->id])]) }}@endif · {{ Display::date($s->voucher_date) }}@if ($s->status !== 'posted') · {{ __('petty_cash.reversal') }}@endif</span>
                        <span class="font-medium">{{ Money::show((int) $s->total_paisa - (int) $s->paid_paisa) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <script>
        (function () {
            const form = document.querySelector('[data-settle]');
            if (!form) return;
            const open = parseFloat(form.dataset.open) || 0;
            const bn = '০১২৩৪৫৬৭৮৯';
            const num = (v) => parseFloat(String(v || '').replace(/[০-৯]/g, (d) => bn.indexOf(d)).replace(/,/g, '')) || 0;
            const returned = form.querySelector('[name="returned_amount"]');
            const extra = form.querySelector('[name="extra_paid"]');
            let touched = false;
            [returned, extra].forEach((el) => el && el.addEventListener('input', () => { touched = true; }));
            const fill = () => {
                if (touched) return;
                let costs = 0;
                form.querySelectorAll('[data-row] input[name$="[amount]"]').forEach((el) => { costs += num(el.value); });
                const diff = Math.round((open - costs) * 100) / 100;
                if (returned) returned.value = diff > 0 ? diff.toFixed(2) : '';
                if (extra) extra.value = diff < 0 ? (-diff).toFixed(2) : '';
            };
            form.addEventListener('input', (e) => { if (e.target.name && e.target.name.endsWith('[amount]')) fill(); });
            const add = form.querySelector('[data-add-row]');
            add && add.addEventListener('click', () => {
                const rows = form.querySelector('[data-rows]');
                const all = rows.querySelectorAll('[data-row]');
                if (all.length >= parseInt(add.dataset.max, 10)) return;
                const copy = all[all.length - 1].cloneNode(true);
                const index = all.length;
                copy.querySelectorAll('[name]').forEach((el) => {
                    el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + index + ']');
                    if (el.id) el.id = el.id.replace(/lines_\d+_/, 'lines_' + index + '_');
                    if (el.tagName === 'SELECT') el.selectedIndex = 0; else el.value = '';
                });
                copy.querySelectorAll('label[for]').forEach((el) => { el.htmlFor = el.htmlFor.replace(/lines_\d+_/, 'lines_' + index + '_'); });
                copy.querySelectorAll('[role="alert"], .text-red-700').forEach((el) => el.remove());
                rows.appendChild(copy);
            });
            fill();
        })();
    </script>
</x-layouts.panel>
