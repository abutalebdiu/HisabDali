{{--
    M14.05 Close a shift: the figures so far, the cash counted (typed, or
    added up from the notes), the difference while typing, the reason when
    it is above the tolerance, and money handed over to another account.
    Warns when this browser still holds bills made without internet
    (M14.06). The expected figure shown is sent back; when a bill came in
    meanwhile, the server shows the new one instead of saving. Written by
    hand (batch 10).
    Needs: $posShift, $report, $tolerance, $reasonRange, $notes, $accounts.
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $expected = (int) $report['cash']['expected'];
@endphp
<x-layouts.panel :title="__('pos_shifts.close_title', ['number' => $posShift->number])">
    <a href="{{ route('panel.pos_shifts.show', $posShift) }}" class="btn-link !px-0 text-sm">← {{ $posShift->number }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-1">{{ __('pos_shifts.close_title', ['number' => $posShift->number]) }}</h1>
    <p class="text-sm text-gray-600 mb-4">{{ $posShift->outlet?->name }} · {{ __('pos_shifts.since', ['time' => Display::digits($posShift->opened_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')), 'name' => $posShift->opener?->name]) }}</p>

    <p class="alert-error" role="alert" data-unsent hidden></p>

    @include('pos::pos_shifts._figures')

    <form method="POST" action="{{ route('panel.pos_shifts.close_store', $posShift) }}" class="card mt-4 space-y-4" novalidate id="close-form">
        @csrf
        <input type="hidden" name="expected_seen_paisa" value="{{ $expected }}">

        @if ($notes !== [])
            <details @if (old('notes')) open @endif>
                <summary class="cursor-pointer font-medium">{{ __('pos_shifts.notes_helper') }}</summary>
                <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 mt-3">
                    @foreach ($notes as $note)
                        <div>
                            <label for="note_{{ $note }}" class="label">{{ __('cash_counts.note_label', ['note' => Display::digits((string) $note)]) }}</label>
                            <input type="text" inputmode="numeric" id="note_{{ $note }}" name="notes[{{ $note }}]" value="{{ old('notes.'.$note) }}" class="input" data-note="{{ $note }}" maxlength="5">
                        </div>
                    @endforeach
                </div>
                @error('notes')<p class="error">{{ $message }}</p>@enderror
            </details>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <x-form.number name="counted_cash" :label="__('pos_shifts.fields.counted_cash')" :value="old('counted_cash')" :decimals="2" required />
            <div>
                <p class="label">{{ __('pos_shifts.fields.difference') }}</p>
                <p id="difference" class="text-lg font-semibold" aria-live="polite">—</p>
                <p class="help">{{ __('pos_shifts.tolerance_help', ['tolerance' => Money::show($tolerance)]) }}</p>
            </div>
            <div class="sm:col-span-2">
                <x-form.text name="reason" :label="__('pos_shifts.fields.reason')" :value="old('reason')" maxlength="{{ $reasonRange[1] }}" :help="__('pos_shifts.reason_help')" />
            </div>
            @if ($accounts !== [])
                <x-form.select name="handover_account_id" :label="__('pos_shifts.fields.handover_account_id')" :value="old('handover_account_id')" :options="$accounts" :help="__('pos_shifts.handover_help')" />
                <x-form.number name="handover_amount" :label="__('pos_shifts.fields.handover_amount')" :value="old('handover_amount')" :decimals="2" />
            @endif
        </div>
        <p class="text-sm">{{ __('pos_shifts.fields.left') }}: <span id="left" class="font-semibold">—</span></p>

        <div class="flex flex-wrap gap-2">
            <button type="submit" class="btn-primary">{{ __('pos_shifts.close_button') }}</button>
            <a href="{{ route('panel.pos_shifts.show', $posShift) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>

    @include('pos::pos.partials.core')
    <script>
        (() => {
            const P = window.HisabPos;
            const form = document.getElementById('close-form');
            const expected = @js($expected);
            const bn = @js(app()->getLocale() === 'bn');
            const words = @js(__('pos_shifts.live'));
            const out = document.getElementById('difference'), left = document.getElementById('left');
            const amount = form.querySelector('[name="counted_cash"]'), handover = form.querySelector('[name="handover_amount"]');
            const local = (s) => bn ? String(s).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : String(s);
            const show = (p) => '৳' + local((Math.abs(p) / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
            const update = (fromNotes) => {
                if (fromNotes) {
                    const sum = [...form.querySelectorAll('[data-note]')].reduce((s, el) => s + (parseInt(P.digits(el.value), 10) || 0) * Number(el.dataset.note) * 100, 0);
                    amount.value = sum > 0 ? P.taka(sum) : '';
                }
                if (P.digits(amount.value).trim() === '') { out.textContent = '—'; out.className = 'text-lg font-semibold'; left.textContent = '—'; return; }
                const counted = P.paisa(amount.value), d = counted - expected;
                out.textContent = d === 0 ? words.match : (d < 0 ? words.short : words.over) + ' ' + show(d);
                out.className = 'text-lg font-semibold ' + (d === 0 ? 'text-emerald-700' : 'text-rose-700');
                left.textContent = show(Math.max(0, counted - (handover ? P.paisa(handover.value) : 0)));
            };
            form.querySelectorAll('[data-note]').forEach((el) => el.addEventListener('input', () => update(true)));
            amount.addEventListener('input', () => update(false));
            handover?.addEventListener('input', () => update(false));
            update(false);

            // M14.06: bills this browser has not sent yet are not in the expected cash.
            const waiting = P.waitingAt(@js((string) $posShift->business_id), @js((string) $posShift->pos_outlet_id));
            if (waiting > 0) {
                const box = document.querySelector('[data-unsent]');
                box.textContent = @js(__('pos_shifts.unsent')).replace(':count', local(waiting));
                box.hidden = false;
            }
        })();
    </script>
</x-layouts.panel>
