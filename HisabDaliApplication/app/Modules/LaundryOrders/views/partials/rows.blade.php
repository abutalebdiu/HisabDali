{{--
    M43.01 Rows of clothes: garment with work in one box, how many with a big
    minus and plus, and folded: another price, a note. All rows are in the
    page; the script hides empty ones, copies the last one when more are
    needed and adds up the prices of the list. "More rows" without the script
    sends the form and comes back with more. Needs OrderForm::data(), $from (number of the first row). Added by
    hand (batch 27).
--}}
@for ($i = $from; $i < $from + $rows; $i++)
    @php $row = $start[$i - $from] ?? []; $what = (string) old("lines.$i.what", $row['what'] ?? ''); $open = filled(old("lines.$i.price")) || filled(old("lines.$i.note")) || $errors->has("lines.$i.price") || $errors->has("lines.$i.note"); @endphp
    <div class="mt-3 border-t border-gray-100 pt-3" data-row @if ($i > $from && $what === '') data-spare @endif>
        <div class="flex flex-wrap items-end gap-2">
            <div class="w-full min-w-0 sm:w-auto sm:flex-1"><label for="what_{{ $i }}" class="label">{{ __('laundry_orders.form.what') }}</label>
                <select id="what_{{ $i }}" name="lines[{{ $i }}][what]" data-what @class(['input', 'input-error' => $errors->has("lines.$i.garment_id") || $errors->has("lines.$i.work_id") || $errors->has("lines.$i.what")])>
                    <option value="">{{ __('laundry_orders.form.choose') }}</option>
                    @foreach ($groups as $group => $list)<optgroup label="{{ $group }}">@foreach ($list as $value => $label)<option value="{{ $value }}" @selected($what === $value)>{{ $label }}</option>@endforeach</optgroup>@endforeach
                </select></div>
            <div><label for="qty_{{ $i }}" class="label">{{ __('laundry_orders.form.qty') }}</label>
                <div class="flex gap-1"><button type="button" class="btn-secondary !px-4 text-xl" data-step="-1" hidden aria-label="{{ __('laundry_orders.form.minus') }}">−</button>
                    <input type="text" inputmode="decimal" id="qty_{{ $i }}" name="lines[{{ $i }}][qty]" value="{{ old("lines.$i.qty", \App\Support\Display::number($row['qty'] ?? '1')) }}" maxlength="8" data-qty @class(['input !w-20 text-center', 'input-error' => $errors->has("lines.$i.qty")])>
                    <button type="button" class="btn-secondary !px-4 text-xl" data-step="1" hidden aria-label="{{ __('laundry_orders.form.plus') }}">+</button></div></div>
            <div data-kilo><label for="pieces_{{ $i }}" class="label">{{ __('laundry_orders.form.pieces') }}</label><input type="text" inputmode="numeric" id="pieces_{{ $i }}" name="lines[{{ $i }}][pieces]" value="{{ old("lines.$i.pieces", \App\Support\Display::number($row['pieces'] ?? '')) }}" maxlength="4" @class(['input !w-24', 'input-error' => $errors->has("lines.$i.pieces")])></div>
        </div>
        @foreach (['garment_id', 'work_id', 'what', 'qty', 'pieces'] as $f)@error("lines.$i.$f")<p class="error">{{ $message }}</p>@enderror @endforeach
        <details class="mt-1 text-sm" @if ($open) open @endif><summary class="cursor-pointer text-emerald-800">{{ __($ownPrice ? 'laundry_orders.form.line_more' : 'laundry_orders.form.line_note') }}</summary>
            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                @if ($ownPrice)<x-form.number :name="'lines['.$i.'][price]'" :label="__('laundry_orders.form.price')" />@endif
                <x-form.text :name="'lines['.$i.'][note]'" :label="__('laundry_orders.form.note')" maxlength="200" />
            </div>
        </details>
        @unless ($ownPrice)@error("lines.$i.price")<p class="error">{{ $message }}</p>@enderror @endunless
    </div>
@endfor
<input type="hidden" name="more_rows" value="{{ (int) old('more_rows', 0) }}">
<div class="mt-3 flex flex-wrap items-center gap-3"><button type="submit" name="more" value="1" class="btn-secondary" data-more formnovalidate>+ {{ __('laundry_orders.form.more') }}</button><p class="font-medium" data-sum hidden>{{ __('laundry_orders.form.sum') }}<span></span></p></div>
<script>
    (() => {
        const prices = {{ Js::from($prices) }}, due = {{ Js::from($dueBy) }}, bangla = '০১২৩৪৫৬৭৮৯', en = @js(app()->getLocale() === 'en');
        const num = (text) => parseFloat(String(text).replace(/[০-৯]/g, (c) => bangla.indexOf(c))) || 0;
        const say = (text) => en ? String(text) : String(text).replace(/\d/g, (c) => bangla[c]);
        const more = document.querySelector('[data-more]'), box = more.closest('form'), sum = box.querySelector('[data-sum]'), day = box.querySelector('[name=due_on]');
        let own = !!day && day.value !== '';
        day?.addEventListener('input', () => { own = day.value !== ''; });
        const spare = () => [...box.querySelectorAll('[data-spare]')];
        const add = () => {
            let paisa = 0, last = '';
            box.querySelectorAll('[data-row]').forEach((row) => {
                const what = row.querySelector('[data-what]').value, price = num(row.querySelector('[name$="[price]"]')?.value ?? '');
                row.querySelector('[data-kilo]').hidden = !what.startsWith(':');
                if (what === '') return;
                paisa += Math.round((price > 0 ? price * 100 : prices[what] ?? 0) * num(row.querySelector('[data-qty]').value));
                const on = due[what.split(':')[1]] ?? ''; if (on > last) last = on;
            });
            sum.hidden = paisa === 0;
            sum.querySelector('span').textContent = '৳' + say((paisa / 100).toLocaleString('en-IN'));
            if (day && !own && !@js((bool) ($editing ?? false))) day.value = last;
        };
        spare().forEach((row) => { row.hidden = true; });
        const copy = () => {
            const rows = box.querySelectorAll('[data-row]'), last = rows[rows.length - 1], i = Number(last.querySelector('[data-what]').name.match(/\d+/)[0]), n = i + 1;
            if (n >= {{ $most }}) return null;
            const hold = document.createElement('div');
            hold.innerHTML = last.outerHTML.replaceAll('lines[' + i + ']', 'lines[' + n + ']').replaceAll('lines_' + i + '_', 'lines_' + n + '_').replace(new RegExp('(what|qty|pieces)_' + i + '"', 'g'), '$1_' + n + '"');
            const row = hold.firstElementChild;
            row.querySelectorAll('input').forEach((el) => { el.value = el.hasAttribute('data-qty') ? say(1) : ''; });
            row.querySelector('select').selectedIndex = 0; row.querySelectorAll('.error').forEach((el) => el.remove()); row.querySelector('details').open = false;
            last.after(row);
            return row;
        };
        more.addEventListener('click', (e) => {
            const row = spare()[0] ?? copy();
            if (!row) return;
            e.preventDefault();
            row.hidden = false; row.removeAttribute('data-spare'); row.querySelector('select').focus();
        });
        box.querySelectorAll('[data-step]').forEach((b) => { b.hidden = false; });
        box.addEventListener('click', (e) => { const b = e.target.closest('[data-step]'); if (!b) return; const q = b.parentElement.querySelector('[data-qty]'); q.value = say(Math.max(1, num(q.value) + Number(b.dataset.step))); add(); });
        box.addEventListener('input', add); box.addEventListener('change', add);
        add();
    })();
</script>
