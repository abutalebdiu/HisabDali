{{-- M61.03 Sacks of one farmer go out, with their rent for who may make rent bills. Needs $person, $season, $lots, $lot, $other, $held, $whys, $mayRent, $rents, $open, $before, $free, $first, $payments, $payment, $today, $formKey. Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('cold_outs.let_go')">
    <a href="{{ route('panel.cold_outs.index') }}" class="btn-link !px-0">← {{ __('cold_outs.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $person->name }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $season->name }}, {{ __('cold_lots.until', ['day' => Display::date($season->ends_on)]) }}</p>
    <form method="POST" action="{{ route('panel.cold_outs.store') }}" class="max-w-2xl space-y-4" novalidate id="cold_out">
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        <input type="hidden" name="party_id" value="{{ $person->getKey() }}">
        @error('sacks')<p class="error" role="alert">{{ $message }}</p>@enderror
        <ul class="card divide-y divide-gray-100 !py-1">
            @foreach ($lots as $l)
                @php $id = (string) $l->getKey(); $can = max(0, $l->left - $held[$id]); $only = $lots->count() === 1 || $lot === $id; @endphp
                <li class="grid gap-3 py-3 sm:grid-cols-[1fr_10rem] sm:items-start" data-lot @if ($mayRent) data-rent="{{ $rents[$id] ?? 0 }}" data-open="{{ $open[$id] }}" @endif>
                    <span><span class="font-medium">{{ __('cold_lots.slip_n', ['n' => Display::number($l->slip_no)]) }}</span> · {{ $l->goodsLabel() }}
                        <span class="block text-sm text-gray-600">{{ __('cold_lots.left_n', ['n' => Display::number($l->left)]) }} · {{ \App\Modules\ColdLots\Support\ColdLots::where($l) }}</span>
                        @if ($held[$id] > 0)<span class="block text-sm text-amber-900">{{ __('cold_lots.held', ['n' => Display::number($held[$id]), 'why' => $whys[$id] ?? '']) }}</span>@endif
                        @if ($mayRent)<span class="block text-sm text-gray-600">@if ($open[$id] === 0){{ __('cold_outs.rent_done') }}@elseif (($rents[$id] ?? null) === null)<span class="text-amber-900">{{ __('cold_outs.rent_none') }}</span>@allowed('agri.rice_mill.storage.manage') <a href="{{ route('panel.cold_lots.edit', $l) }}" class="underline">{{ __('cold_outs.set_rent') }}</a>@endallowed @else{{ __('cold_outs.rent_each', ['n' => Money::show($rents[$id])]) }}@if ($open[$id] < $l->left) ({{ __('cold_outs.rent_part', ['n' => Display::number($open[$id])]) }})@endif @endif</span>@endif</span>
                    <x-form.number name="sacks[{{ $id }}]" :label="__('cold_outs.fields.sacks')" :value="$only ? $can : null" :decimals="0" class="text-lg" />
                </li>
            @endforeach
        </ul>
        @if ($other > 0)<p class="text-sm text-gray-600">{{ __('cold_outs.other_season', ['n' => Display::number($other)]) }}</p>@endif
        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.text name="taken_by" :label="__('cold_outs.fields.taken_by')" maxlength="120" :placeholder="__('cold_outs.self')" :help="__('cold_outs.help.taken_by')" />
            <x-form.date name="out_on" :label="__('cold_outs.fields.out_on')" :value="$today" :max="$today" required />
            <div class="sm:col-span-2"><x-form.text name="note" :label="__('cold_outs.fields.note')" maxlength="300" /></div>
        </section>
        @if ($mayRent)
            <section class="card space-y-3">
                <h2 class="text-lg font-semibold">{{ __('cold_outs.rent') }}</h2>
                <p class="text-lg" data-total hidden>{{ __('cold_outs.rent_now') }} <span class="font-semibold" data-sum></span></p>
                @if ($free > 0)<p class="text-sm">{{ __('cold_outs.free', ['n' => Money::show($free)]) }}</p>@endif
                @if ($before > 0)<p class="text-sm text-amber-900">{{ __('cold_outs.before', ['n' => Money::show($before)]) }}</p>@endif
                <fieldset class="space-y-2"><legend class="label">{{ __('cold_outs.paid_how') }}</legend>
                    @php $pay = is_string(old('pay')) ? old('pay') : 'all'; @endphp
                    @foreach (['all', 'part'] as $k)<label class="flex items-center gap-2"><input type="radio" name="pay" value="{{ $k }}" @checked($pay === $k)> {{ __('cold_outs.pays.'.$k) }}</label>@endforeach</fieldset>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.number name="paid" :label="__('cold_outs.fields.paid')" class="text-lg" :help="__('cold_outs.help.paid')" />
                    <x-form.select name="payment_account_id" :label="__('cold_outs.fields.payment_account_id')" :options="$payments" :value="$payment" />
                    <x-form.number name="discount" :label="__('cold_outs.fields.discount')" />
                </div>
                <x-form.checkbox name="owed_ok" :label="__('cold_outs.fields.owed_ok')" :help="$first ? __('cold_outs.help.owed_ok') : null" />
                <x-form.text name="owed_word" :label="__('cold_outs.fields.owed_word')" maxlength="200" />
            </section>
        @endif
        <div class="flex gap-2"><button type="submit" class="btn-primary !py-3">{{ __('cold_outs.let_go') }}</button><a href="{{ route('panel.cold_outs.index') }}" class="btn-secondary !py-3">{{ __('ui.cancel') }}</a></div>
    </form>
    @if ($mayRent)
        <script>
            (() => { const form = document.getElementById('cold_out'), box = form.querySelector('[data-total]'), bn = '০১২৩৪৫৬৭৮৯';
                const read = v => parseInt(String(v).replace(/[০-৯]/g, d => bn.indexOf(d)).replace(/[^0-9]/g, ''), 10) || 0;
                const show = () => { let sum = 0; form.querySelectorAll('[data-lot]').forEach(li => { sum += Math.min(read(li.querySelector('input').value), Number(li.dataset.open)) * Number(li.dataset.rent); });
                    box.hidden = false; box.querySelector('[data-sum]').textContent = '৳' + (sum / 100).toLocaleString(document.documentElement.lang === 'bn' ? 'bn-BD' : 'en-IN'); };
                form.addEventListener('input', show); show(); })();
        </script>
    @endif
</x-layouts.panel>
