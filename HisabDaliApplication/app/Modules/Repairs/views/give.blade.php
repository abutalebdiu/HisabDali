{{-- M63.03 The thing goes back: the parts, the work or the fee for looking, a discount, the money. Needs $ticket, $money, $plan (RepairMoney::proposal), $days, $accounts, $cash, $key. Added by hand (batch 38). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $taka = fn (?int $paisa) => $paisa === null ? null : ($paisa === 0 ? '0' : rtrim(rtrim(Money::toTaka($paisa), '0'), '.')); $failed = $ticket->failed(); $kept = collect((array) $ticket->came)->filter(fn ($how) => $how === 'kept')->keys()->map(fn ($w) => __('repairs.came.'.$w))->push($ticket->came_words)->filter()->implode(', ');
    $now = max(0, $plan['total'] - $money['free']); $over = max(0, $money['free'] - $plan['total']);
@endphp
<x-layouts.panel :title="__('repairs.give.title')">
    <a href="{{ route('panel.repairs.show', $ticket) }}" class="btn-link !px-0">← {{ __('repairs.one', ['n' => $ticket->number()]) }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('repairs.give.title') }}: {{ $ticket->number() }} · {{ $ticket->name() }}</h1>
    <form method="POST" action="{{ route('panel.repairs.give.save', $ticket) }}" class="max-w-2xl space-y-4" novalidate data-give>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        <section class="card">@include('repairs::partials.thing')@if ($kept !== '')<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('repairs.give.came', ['list' => $kept]) }}</p>@endif</section>
        <section class="card">
            @if ($failed)<p class="text-sm">{{ __('repairs.give.failed') }}</p>@elseif ($ticket->free)<p class="text-sm">{{ __('repairs.give.free') }}</p>@elseif ($ticket->price_paisa > 0)<p class="text-sm">{{ __('repairs.give.told', ['sum' => Money::show($ticket->price_paisa)]) }}</p>@endif
            @unless ($failed)@foreach ($ticket->parts as $part)<div class="mt-2 grid grid-cols-2 items-end gap-3"><p class="pb-2">{{ $part->name }} × {{ $part->qtyText() }}</p><x-form.number :name="'rates['.$part->getKey().']'" :label="__('repairs.fields.rate')" :value="$taka($plan['rates'][(string) $part->getKey()] ?? null)" data-qty="{{ (float) $part->qty }}" /></div>@endforeach @endunless
            <div class="mt-3"><x-form.number name="work" :label="__($failed ? 'repairs.fields.fee' : 'repairs.fields.work')" :value="$plan['work'] > 0 ? $taka($plan['work']) : null" data-qty="1" /></div>
            <details class="mt-3" @if (filled(old('discount_value')) || $errors->has('discount_value')) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('repairs.give.discount') }}</summary><div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="discount_value" :label="__('repairs.fields.discount_value')" /><x-form.select name="discount_type" :label="__('repairs.fields.discount_type')" :options="__('repairs.discount_types')" value="amount" /></div></details>
        </section>
        <section class="card">
            <p class="flex justify-between gap-3"><span>{{ __('repairs.give.expected') }}</span><span class="font-semibold" data-total>{{ Money::show($plan['total']) }}</span></p>
            @if ($plan['vat'] > 0)<p class="text-sm text-gray-600">{{ __('repairs.give.vat', ['sum' => Money::show($plan['vat'])]) }}</p>@endif
            <p class="flex justify-between gap-3"><span>{{ __('repairs.give.paid') }}</span><span>{{ Money::show($money['free']) }}</span></p>
            <div class="mt-3 grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('repairs.give.now')" :value="$now > 0 ? $taka($now) : null" :help="__('repairs.give.paid_help')" /><x-form.select name="account_id" :label="__('repairs.fields.account_id')" :options="$accounts" :value="$cash" /></div>
            @if ($money['free'] > 0)<fieldset class="mt-3"><legend class="label">{{ __('repairs.give.rest') }}@if ($over > 0) ({{ Money::show($over) }})@endif</legend>@foreach (['back', 'later', ...(Access::allows('commerce.phone_shop.repair.manage') ? ['keep'] : [])] as $one)<label class="flex items-center gap-2 py-1"><input type="radio" name="rest" value="{{ $one }}" @checked(old('rest', 'back') === $one)> {{ __('repairs.give.rests.'.$one) }}</label>@endforeach</fieldset>@endif
            @error('override_reason')<div class="mt-2"><x-form.text name="override_reason" :label="__('repairs.fields.override_reason')" maxlength="200" /></div>@enderror
            @if (! $failed && $days > 0)<p class="mt-3 text-sm text-gray-700">{{ __('repairs.give.warranty', ['n' => Display::number($days)]) }}</p>@endif
        </section>
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('repairs.give.save') }}</button>
    </form>
    @if ($plan['vat'] === 0)
    <script>
        (() => {
            // Only a help: the bill is reckoned again when it is saved.
            const box = document.querySelector('[data-give]'), bangla = '০১২৩৪৫৬৭৮৯', en = @js(app()->getLocale() === 'en'), paid = box.querySelector('[name=paid]'), before = {{ (int) $money['free'] }} / 100;
            const num = (t) => parseFloat(String(t ?? '').replace(/[০-৯]/g, (c) => bangla.indexOf(c)).replace(/,/g, '')) || 0, say = (t) => en ? String(t) : String(t).replace(/\d/g, (c) => bangla[c]);
            let typed = false;
            paid.addEventListener('input', () => { typed = true; });
            box.addEventListener('input', (e) => {
                if (e.target === paid) return;
                let sum = 0; box.querySelectorAll('[data-qty]').forEach((el) => { sum += num(el.value) * parseFloat(el.dataset.qty); });
                const off = num(box.querySelector('[name=discount_value]').value); sum -= box.querySelector('[name=discount_type]').value === 'percent' ? sum * off / 100 : off; sum = Math.max(0, Math.round(sum * 100) / 100);
                box.querySelector('[data-total]').textContent = '৳' + say(sum.toLocaleString('en-IN'));
                if (!typed) paid.value = sum > before ? say(Math.round((sum - before) * 100) / 100) : '';
            });
        })();
    </script>
    @endif
</x-layouts.panel>
