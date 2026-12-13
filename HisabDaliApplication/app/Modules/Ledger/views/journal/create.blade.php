{{--
    M13.11 Manual journal entry (owner only; stand-in, see JournalController).
    Date, details and up to hisabdali.ledger.manual_lines_max lines, each an
    account with a debit or a credit in taka (Bangla or English digits).
    Empty lines are skipped. The running totals below are a help only; the
    server checks the balance (ManualJournalRequest, Posting). The hidden
    token makes a double press post once.
--}}
@php
    $old = (array) old('lines', []);
    $count = max($rows, count($old));
@endphp

<x-layouts.panel :title="__('ledger.manual.title')">
    <a href="{{ route('panel.journal.index') }}" class="btn-link !px-0 text-sm">← {{ __('ledger.journal.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-1">{{ __('ledger.manual.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('ledger.manual.intro') }}</p>

    <form method="POST" action="{{ route('panel.journal.store') }}" class="card" novalidate id="manual-entry">
        @csrf
        <input type="hidden" name="token" value="{{ old('token', $token) }}">

        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.text type="date" name="entry_date" :label="__('ledger.manual.entry_date')" :value="$today" :max="$today" required />
            <x-form.text name="memo" :label="__('ledger.manual.memo')" :help="__('ledger.manual.memo_help')" required maxlength="250" />
        </div>

        <h2 class="font-semibold mt-6 mb-1">{{ __('ledger.fields.lines') }}</h2>
        <p class="text-xs text-gray-500 mb-3">{{ __('ledger.manual.how') }}</p>
        @error('lines')<p class="alert-error">{{ $message }}</p>@enderror

        <div class="space-y-3" data-lines>
            @for ($i = 0; $i < $count; $i++)
                <fieldset class="rounded-lg border border-gray-200 p-3 grid gap-3 sm:grid-cols-12" data-line>
                    <legend class="px-1 text-xs text-gray-500">{{ __('ledger.manual.line', ['n' => \App\Support\Display::number($i + 1)]) }}</legend>
                    <div class="sm:col-span-5">
                        <x-form.select :name="'lines['.$i.'][account_id]'" :label="__('ledger.manual.account')" :value="$old[$i]['account_id'] ?? null" :options="$accounts" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-form.text :name="'lines['.$i.'][debit]'" :label="__('ledger.manual.debit')" :value="$old[$i]['debit'] ?? null" inputmode="decimal" data-debit />
                    </div>
                    <div class="sm:col-span-2">
                        <x-form.text :name="'lines['.$i.'][credit]'" :label="__('ledger.manual.credit')" :value="$old[$i]['credit'] ?? null" inputmode="decimal" data-credit />
                    </div>
                    <div class="sm:col-span-3">
                        <x-form.text :name="'lines['.$i.'][note]'" :label="__('ledger.manual.note')" :value="$old[$i]['note'] ?? null" maxlength="200" />
                    </div>
                </fieldset>
            @endfor
        </div>

        @if ($count < $maxRows)
            <button type="button" class="btn-link !px-0 mt-2" data-add-line>+ {{ __('ledger.manual.line', ['n' => '']) }}</button>
        @endif

        <p class="mt-4 text-sm text-gray-700" aria-live="polite">
            {{ __('ledger.journal.debit') }}: <span data-total-debit>০</span> · {{ __('ledger.journal.credit') }}: <span data-total-credit>০</span>
        </p>

        <div class="flex flex-wrap gap-2 mt-6">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.journal.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>

    <script>
        (() => {
            const form = document.getElementById('manual-entry');
            const box = form.querySelector('[data-lines]');
            const max = {{ (int) $maxRows }};
            const bn = '০১২৩৪৫৬৭৮৯';
            const toEn = (s) => String(s || '').replace(/[০-৯]/g, (d) => bn.indexOf(d)).replace(/,/g, '').trim();
            const show = (n) => {
                const text = n.toFixed(2);
                return document.documentElement.lang === 'bn' ? text.replace(/[0-9]/g, (d) => bn[d]) : text;
            };
            const total = () => {
                let d = 0, c = 0;
                box.querySelectorAll('[data-debit]').forEach((el) => { d += parseFloat(toEn(el.value)) || 0; });
                box.querySelectorAll('[data-credit]').forEach((el) => { c += parseFloat(toEn(el.value)) || 0; });
                form.querySelector('[data-total-debit]').textContent = show(d);
                form.querySelector('[data-total-credit]').textContent = show(c);
            };
            box.addEventListener('input', total);
            total();

            const add = form.querySelector('[data-add-line]');
            add?.addEventListener('click', () => {
                const lines = box.querySelectorAll('[data-line]');
                if (lines.length >= max) { add.remove(); return; }
                const next = lines.length;
                const copy = lines[lines.length - 1].cloneNode(true);
                copy.querySelectorAll('[name]').forEach((el) => {
                    el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + next + ']');
                    el.id = el.id.replace(/lines_\d+_/, 'lines_' + next + '_');
                    el.value = '';
                    el.removeAttribute('aria-invalid');
                });
                copy.querySelectorAll('label[for]').forEach((el) => { el.htmlFor = el.htmlFor.replace(/lines_\d+_/, 'lines_' + next + '_'); });
                copy.querySelectorAll('[id$="_error"], .field-error').forEach((el) => el.remove());
                const legend = copy.querySelector('legend');
                if (legend) legend.textContent = legend.textContent.replace(/[0-9০-৯]+/, show(next + 1).replace(/[.,].*$/, ''));
                box.appendChild(copy);
                if (next + 1 >= max) add.remove();
            });
        })();
    </script>
</x-layouts.panel>
