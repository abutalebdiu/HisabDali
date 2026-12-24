{{-- M50.02 Money of many flats in one press (/panel/flat_charges/sheet). Needs what TakeController::sheet gives. Added by hand (batch 31). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Modules\Ledger\Support\Money; use App\Support\Display; $again = old('form_key') !== null; @endphp
<x-layouts.panel :title="__('flat_charges.sheet.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('flat_charges.sheet.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('flat_charges.sheet.help') }}</p>
    @include('flat_charges::partials.nav')
    <form method="GET" action="{{ route('panel.flat_charges.sheet') }}" class="mb-3 flex flex-wrap items-end gap-2" role="search">
        <div><label for="f_day" class="label">{{ __('flat_charges.fields.day') }}</label><input type="date" id="f_day" name="day" value="{{ $day }}" max="{{ now('Asia/Dhaka')->toDateString() }}" class="input"></div>
        <div class="min-w-0 flex-1 sm:max-w-xs"><label for="f_q" class="label">{{ __('flats.list.search') }}</label><input type="search" id="f_q" name="q" value="{{ $words }}" class="input"></div><button type="submit" class="btn-secondary">{{ __('flat_charges.buttons.show') }}</button>
    </form>
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ $words !== '' ? __('ui.no_match') : __('flat_charges.none_yet') }}</p>@else
        <form method="POST" action="{{ route('panel.flat_charges.sheet.store', array_filter(['q' => $words, 'page' => $rows->currentPage() > 1 ? $rows->currentPage() : null])) }}" class="max-w-3xl space-y-3" novalidate id="flat_sheet">@csrf <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="day" value="{{ $day }}">
            <div class="card grid gap-3 sm:grid-cols-2"><p class="text-sm"><span class="block text-gray-600">{{ __('flat_charges.fields.day') }}</span><strong class="text-base">{{ SheetList::date($day) }}</strong></p><x-form.select name="account_id" :label="__('flat_charges.fields.account_id')" :options="$accounts" :value="$account" required /></div>
            @foreach (['day', 'rows'] as $f)@error($f)<p class="alert-error" role="alert">{{ $message }}</p>@enderror @endforeach
            <ul class="card divide-y divide-gray-100 !p-0">@foreach ($rows as $r)
                <li class="px-4 py-3" data-row><div class="flex flex-wrap items-center gap-3">
                    <div class="min-w-0 flex-1"><strong class="text-base">{{ $r->flat->label() }}</strong> <span class="text-sm text-gray-600">{{ $r->party?->name }}</span><span class="block text-xs">@include('flat_charges::partials.state', ['state' => $r->state])</span></div>
                    @if ($r->ask > 0)<label class="flex shrink-0 items-center gap-2 rounded-lg border border-gray-300 px-3 py-2 text-sm"><input type="hidden" name="rows[{{ $r->id }}][ask]" value="{{ $r->ask }}"><input type="checkbox" name="rows[{{ $r->id }}][full]" value="1" class="h-6 w-6 rounded border-gray-300 text-emerald-600" data-full="{{ $r->ask / 100 }}" aria-label="{{ __('flat_charges.sheet.full_of', ['flat' => $r->flat->label(), 'sum' => SheetList::sum($r->ask)]) }}" @checked($again && old("rows.{$r->id}.full"))> {{ SheetList::sum($r->ask) }}</label>@endif
                    <div class="w-28"><input type="text" inputmode="decimal" autocomplete="off" name="rows[{{ $r->id }}][sum]" value="{{ old("rows.{$r->id}.sum") }}" @class(['input text-right', 'input-error' => $errors->has("rows.{$r->id}.sum")]) placeholder="{{ __('flat_charges.sheet.other') }}" aria-label="{{ __('flat_charges.sheet.sum_of', ['flat' => $r->flat->label()]) }}" data-sum></div></div>
                    @if ($r->fine['paisa'] > 0)<div class="mt-2 text-sm"><label class="label" for="fine_{{ $r->id }}">{{ __('flat_charges.sheet.fine', ['sum' => SheetList::sum($r->fine['paisa'])]) }}</label><input id="fine_{{ $r->id }}" type="text" inputmode="decimal" autocomplete="off" name="rows[{{ $r->id }}][fine]" value="{{ $again ? old("rows.{$r->id}.fine") : Display::number(preg_replace('/\.00$/', '', Money::toTaka($r->fine['paisa']))) }}" class="input w-28 text-right" data-fine></div>@endif
                    @foreach (['sum', 'fine'] as $f)@error("rows.{$r->id}.$f")<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach</li>
            @endforeach</ul>
            <div class="card"><x-form.text name="note" :label="__('flat_charges.fields.note')" maxlength="150" /></div>
            <div class="card sticky bottom-2 flex items-center justify-between gap-3 shadow-lg"><p class="text-sm" data-total hidden><span class="text-gray-600">{{ __('flat_charges.sheet.total') }}</span><br><strong class="text-lg tabular-nums" data-money></strong></p><button type="submit" class="btn-primary ml-auto !px-6 !py-3 !text-base">{{ __('flat_charges.sheet.button') }}</button></div>
        </form>
        <div class="mt-3">{{ $rows->links() }}</div>
        <script>
            (() => {
                const form = document.getElementById('flat_sheet'), bn = '০১২৩৪৫৬৭৮৯', isBn = document.documentElement.lang === 'bn';
                const num = (el) => el ? (parseFloat(String(el.value).replace(/[০-৯]/g, (d) => bn.indexOf(d)).replace(/[,\s]/g, '')) || 0) : 0;
                const add = () => {
                    let sum = 0, flats = 0;
                    form.querySelectorAll('[data-row]').forEach((row) => {
                        const own = row.querySelector('[data-sum]'), full = row.querySelector('[data-full]');
                        if (own.value.trim() === '' && ! (full && full.checked)) return;
                        flats++; sum += (own.value.trim() !== '' ? num(own) : parseFloat(full.dataset.full)) + num(row.querySelector('[data-fine]'));
                    });
                    const s = sum.toLocaleString('en-IN', { maximumFractionDigits: 2 }) + ' (' + flats + ')';
                    form.querySelector('[data-money]').textContent = '৳' + (isBn ? s.replace(/[0-9]/g, (d) => bn[d]) : s); form.querySelector('[data-total]').hidden = false;
                };
                form.addEventListener('input', add); form.addEventListener('change', add); add();
            })();
        </script>
    @endif
</x-layouts.panel>
