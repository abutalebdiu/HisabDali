{{-- M66.03 Second step of an order: goods of the lists times the pupils, prices, discount, goods on no list. Works without javascript; the script only shows the total. Needs $school, $groups, $free, $items, $rates, $have, $names, $nameOf, $freeRows, $from, $year, $limit, $today, $formKey. Written by hand (batch 39). --}}
@php use App\Modules\CoreReports\Support\Fmt; use App\Modules\SchoolOrders\Support\Goods; use App\Support\Display; $n = 0; @endphp
<x-layouts.panel :title="__('school_orders.order.add')">
    <a href="{{ $from ? route('panel.school_orders.show', $from->id) : route('panel.school_orders.create', ['school' => $school->id]) }}" class="btn-link !px-0">← {{ $from?->number() ?? __('school_orders.order.step1') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ $school->label() }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __('school_orders.order.step2') }}</p>
    @if ($from)<p class="card mb-4 border-amber-300 bg-amber-50 text-sm text-amber-900">{{ __('school_orders.order.replaces', ['number' => $from->number()]) }}</p>@endif
    <form method="POST" action="{{ route('panel.school_orders.store') }}" class="max-w-3xl space-y-4" novalidate data-order>
        @csrf
        <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $formKey }}"><input type="hidden" name="school_id" value="{{ $school->id }}">
        @if ($from || is_string(old('replaces')))<input type="hidden" name="replaces" value="{{ $from?->id ?? old('replaces') }}">@endif
        @foreach (['lines', 'form', 'bill_discount_value', 'items'] as $field)@error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
        @foreach ($groups as $g)
            <section class="card space-y-3"><h2 class="font-semibold">{{ $g['name'] }}@if ($g['pupils']) · {{ __('school_orders.order.pupils', ['n' => Display::number($g['pupils'])]) }}@endif</h2><input type="hidden" name="pupils[{{ $g['list'] }}]" value="{{ $g['pupils'] }}">
                @foreach ($g['rows'] as $r) @php $item = $items->get($r['item_id']); $i = $n++; @endphp
                    @continue ($item === null)
                    <div class="border-t border-gray-100 pt-3" data-line><input type="hidden" name="lines[{{ $i }}][item]" value="{{ $r['item_id'] }}"><input type="hidden" name="lines[{{ $i }}][list]" value="{{ $g['list'] }}">
                        <p class="text-sm font-medium">{{ $item->name }} <span class="block text-xs font-normal text-gray-600">@if ($r['per'] !== null){{ __('school_orders.order.per', ['n' => Fmt::qty($r['per'])]) }} · @endif{{ __('school_orders.order.have', ['have' => Fmt::qty($have[$r['item_id']] ?? 0), 'need' => Display::number($r['qty'])]) }}</span></p>
                        <div class="mt-1 grid grid-cols-3 gap-2"><x-form.number :name="'lines['.$i.'][qty]'" :label="__('school_orders.fields.qty')" :value="$r['qty']" :decimals="3" data-qty /><x-form.number :name="'lines['.$i.'][rate]'" :label="__('school_orders.fields.rate')" :value="$r['rate'] ?? Goods::taka($rates[$r['item_id']] ?? null)" :decimals="2" data-rate /><x-form.number :name="'lines['.$i.'][percent]'" :label="__('school_orders.fields.percent')" :value="$from ? $r['percent'] : $school->discount()" :decimals="2" data-percent /></div></div>
                @endforeach
            </section>
        @endforeach
        <details class="card" @if ($groups === [] || $free !== [] || collect((array) old('lines'))->contains(fn ($l) => is_array($l) && filled($l['good'] ?? null))) open @endif><summary class="cursor-pointer font-semibold">{{ __('school_orders.order.free') }}</summary><p class="mt-1 text-xs text-gray-600">{{ __('school_orders.help.good') }} {{ __('school_orders.help.unit') }}</p>
            @for ($f = 0; $f < $freeRows; $f++) @php $r = $free[$f] ?? null; $i = 1000 + $f; @endphp
                <div class="mt-3 grid grid-cols-2 gap-2 border-t border-gray-100 pt-3 sm:grid-cols-6" data-line><div class="col-span-2 sm:col-span-6"><x-form.text :name="'lines['.$i.'][good]'" :label="__('school_orders.fields.good')" :value="$r ? ($nameOf[$r['item_id']] ?? '') : null" list="school_goods" maxlength="250" autocomplete="off" /></div>
                    <x-form.number :name="'lines['.$i.'][qty]'" :label="__('school_orders.fields.qty')" :value="$r['qty'] ?? null" :decimals="3" data-qty /><x-form.number :name="'lines['.$i.'][rate]'" :label="__('school_orders.fields.rate')" :value="$r['rate'] ?? null" :decimals="2" data-rate /><x-form.number :name="'lines['.$i.'][percent]'" :label="__('school_orders.fields.percent')" :value="$r ? $r['percent'] : $school->discount()" :decimals="2" data-percent /><div class="sm:col-span-3"><x-form.select :name="'lines['.$i.'][class_key]'" :label="__('school_orders.fields.class_key')" :value="$r['class_key'] ?? null" :options="__('book_lists.options.class_key')" /></div></div>
            @endfor
        </details>
        <section class="card grid gap-3 sm:grid-cols-2">
            <x-form.date name="needed_by" :label="__('school_orders.fields.needed_by')" :value="$from?->needed_by && $from->needed_by->toDateString() >= $today ? $from->needed_by->toDateString() : null" :min="$today" />
            <x-form.number name="year" :label="__('school_orders.fields.year')" :value="Display::digits((string) $year)" :decimals="0" required />
            <div class="sm:col-span-2"><x-form.text name="note" :label="__('school_orders.fields.note')" :value="$from?->quotation->notes" maxlength="300" :help="__('school_orders.help.note_printed')" /></div>
        </section>
        @if ($limit !== null)<p class="text-xs text-gray-600">{{ __('school_orders.help.discount_limit', ['limit' => Display::number($limit)]) }}</p>@endif
        <p class="hidden text-xl font-semibold" data-total data-word="{{ __('school_orders.order.total') }}" aria-live="polite"></p>
        <button type="submit" class="btn-primary !py-3">{{ __('school_orders.order.save') }}</button>
    </form>
    @include('school_orders::partials.names')
    <script>
        (() => {
            const box = document.querySelector('[data-order]'), out = box.querySelector('[data-total]'), lines = [...box.querySelectorAll('[data-line]')];
            const n = (i) => parseFloat((i?.value || '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
            const show = () => {
                const sum = lines.reduce((s, l) => { const a = Math.round(n(l.querySelector('[data-qty]')) * n(l.querySelector('[data-rate]')) * 100); return s + a - Math.round(a * Math.min(100, n(l.querySelector('[data-percent]'))) / 100); }, 0) / 100;
                out.classList.toggle('hidden', sum <= 0);
                out.textContent = out.dataset.word + ': ৳' + sum.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2});
            };
            box.addEventListener('input', show); show();
        })();
    </script>
</x-layouts.panel>
