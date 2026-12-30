{{--
    M82.02 The menu to order from: parts as chips, each size with a number
    field and a big minus and plus. Works without the script (write a number,
    press a button); with it: plus and minus, the sum, finding a dish, words
    for the cook. Fields q[item id] and n[item id]. Needs $sizes
    (Menu::sizes). The buttons at the foot are the slot of the page.
    Added by hand (batch 46).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\RestMenu\Support\Menu; use App\Support\Display;
    $parts = $sizes->groupBy(fn ($s) => (string) $s->dish->section_id);
    $old = fn (string $key) => is_scalar($v = old($key)) ? (string) $v : '';
@endphp
<div data-menu>
    @error('rows')<p class="error mb-2">{{ $message }}</p>@enderror
    @foreach (['q.*', 'n.*'] as $bag)@foreach ($errors->get($bag) as $words)<p class="error mb-2">{{ $words[0] }}</p>@endforeach @endforeach
    <div class="sticky top-0 z-10 -mx-1 mb-2 bg-gray-50 px-1 py-2"><input type="search" data-find hidden class="input mb-2" placeholder="{{ __('rest_orders.form.find') }}" aria-label="{{ __('rest_orders.form.find') }}">
        @if ($parts->count() > 1)<nav class="flex gap-2 overflow-x-auto pb-1 text-sm">@foreach ($parts as $id => $list)<a href="#part-{{ $id }}" class="shrink-0 rounded-full bg-gray-200 px-4 py-2 font-medium text-gray-800">{{ $list->first()->dish->section->name }}</a>@endforeach</nav>@endif</div>
    <noscript><p class="help mb-2">{{ __('rest_orders.form.nothing_js') }}</p></noscript>
    @foreach ($parts as $id => $list)
        <fieldset id="part-{{ $id }}" class="card mb-3 scroll-mt-28" data-part><legend class="float-left mb-1 w-full font-semibold">{{ $list->first()->dish->section->name }}</legend>
            <ul class="clear-both divide-y divide-gray-100">@foreach ($list->groupBy(fn ($s) => (string) $s->dish_id) as $dishSizes)@php $dish = $dishSizes->first()->dish; $out = Menu::isOut($dish); @endphp
                <li class="py-2" data-dish="{{ mb_strtolower($dish->name.' '.$dish->name_en) }}"><p class="font-medium">{{ $dish->title() }}@if ($out) <span class="ml-1 rounded bg-rose-100 px-2 py-0.5 text-sm text-rose-800">{{ __('rest_orders.form.out') }}</span>@endif</p>
                    @if ($dish->note)<p class="text-xs text-gray-600">{{ $dish->note }}</p>@endif
                    @unless ($out)@foreach ($dishSizes as $size)@php $key = (string) $size->item_id; $priced = $size->item->sell_price !== null; @endphp
                        <div class="mt-1 flex items-center justify-between gap-2" data-size data-price="{{ Menu::price($size) }}"><label for="q_{{ $key }}" class="min-w-0 flex-1 text-sm">@if ($dishSizes->count() > 1 || $size->size !== 'full'){{ $size->sizeWord() }} @endif<span class="font-medium">{{ $priced ? Money::show(Menu::price($size)) : __('rest_orders.form.no_price') }}</span></label>
                            @if ($priced)<button type="button" hidden data-note class="btn-link shrink-0">{{ __('rest_orders.form.line_note') }}</button>
                            <div class="flex shrink-0 gap-1"><button type="button" hidden data-step="-1" class="btn-secondary !px-4 !py-3 text-xl" aria-label="{{ __('rest_orders.form.minus') }}: {{ $size->item->name }}">−</button>
                                <input type="text" inputmode="numeric" id="q_{{ $key }}" name="q[{{ $key }}]" value="{{ $old('q.'.$key) }}" maxlength="3" autocomplete="off" data-qty @class(['input !w-16 text-center text-lg', 'input-error' => $errors->has('q.'.$key)])>
                                <button type="button" hidden data-step="1" class="btn-secondary !px-4 !py-3 text-xl" aria-label="{{ __('rest_orders.form.plus') }}: {{ $size->item->name }}">+</button></div>@endif</div>
                        @if ($old('n.'.$key) !== '')<input type="text" name="n[{{ $key }}]" value="{{ $old('n.'.$key) }}" maxlength="200" class="input mt-1" aria-label="{{ __('rest_orders.fields.line_note') }}">@endif
                    @endforeach @endunless</li>@endforeach</ul></fieldset>
    @endforeach
</div>
<div class="sticky bottom-0 z-10 -mx-1 border-t border-gray-200 bg-gray-50 px-1 py-3"><p class="mb-2 text-lg font-semibold" data-sum hidden>{{ __('rest_orders.form.sum') }}: <span></span></p><div class="flex flex-wrap gap-2">{{ $buttons }}</div></div>
<script>
    (() => {
        const box = document.querySelector('[data-menu]'), form = box.closest('form'), sum = form.querySelector('[data-sum]'), find = box.querySelector('[data-find]'), bangla = '০১২৩৪৫৬৭৮৯', en = @js(app()->getLocale() === 'en'), hint = @js(__('rest_orders.form.note_hint'));
        const num = (t) => parseInt(String(t).replace(/[০-৯]/g, (c) => bangla.indexOf(c)), 10) || 0, say = (t) => en ? String(t) : String(t).replace(/\d/g, (c) => bangla[c]);
        const add = () => {
            let paisa = 0;
            box.querySelectorAll('[data-size]').forEach((row) => { const field = row.querySelector('[data-qty]'); if (!field) return; const n = num(field.value); paisa += n * Number(row.dataset.price); row.classList.toggle('bg-emerald-50', n > 0); row.querySelector('[data-note]').hidden = n === 0; });
            sum.hidden = false;
            sum.lastElementChild.textContent = '৳' + say((paisa / 100).toLocaleString('en-IN', {minimumFractionDigits: paisa % 100 ? 2 : 0}));
        };
        box.querySelectorAll('[data-step]').forEach((b) => { b.hidden = false; });
        find.hidden = false;
        box.addEventListener('click', (e) => {
            const step = e.target.closest('[data-step]'), note = e.target.closest('[data-note]');
            if (step) { const field = step.parentElement.querySelector('[data-qty]'), n = Math.max(0, num(field.value) + Number(step.dataset.step)); field.value = n === 0 ? '' : say(n); add(); }
            if (note) {
                const row = note.closest('[data-size]'), name = row.querySelector('[data-qty]').name.replace(/^q/, 'n');
                let field = form.elements[name];
                if (!field) { field = document.createElement('input'); Object.assign(field, {type: 'text', name, maxLength: 200, placeholder: hint, className: 'input mt-1'}); field.setAttribute('aria-label', note.textContent); row.after(field); }
                field.focus();
            }
        });
        box.addEventListener('input', (e) => {
            if (e.target.matches('[data-qty]')) add();
            if (e.target === find) { const w = find.value.trim().toLowerCase(); box.querySelectorAll('[data-dish]').forEach((d) => { d.hidden = w !== '' && !d.dataset.dish.includes(w); }); box.querySelectorAll('[data-part]').forEach((p) => { p.hidden = !p.querySelector('[data-dish]:not([hidden])'); }); }
        });
        box.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target.matches('input')) e.preventDefault(); });
        form.addEventListener('submit', () => box.querySelectorAll('[data-qty]').forEach((f) => { if (num(f.value) === 0) f.disabled = true; }));
        window.addEventListener('pageshow', () => { box.querySelectorAll('[data-qty]').forEach((f) => { f.disabled = false; }); add(); });
    })();
</script>
