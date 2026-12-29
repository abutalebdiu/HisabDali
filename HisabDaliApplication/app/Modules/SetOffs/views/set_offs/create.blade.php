{{-- M57.06 What a person owes us set off against what we owe them. Works without javascript; the script only shows what is left. Needs $party, $open, $proposal, $possible, $formKey, $back. Added by hand (batch 35). --}}
@php use App\Modules\Ledger\Support\Money; $today = now('Asia/Dhaka')->toDateString(); $taka = fn (int $p) => $p > 0 ? Money::toTaka($p) : null; $owe = $open['goods'] + array_sum(array_column($open['loans'], 'left')); @endphp
<x-layouts.panel :title="__('set_offs.title')">
    <a href="{{ $back[0] }}" class="btn-link !px-0">← {{ $back[1] }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('set_offs.title') }}: {{ $party->name }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('set_offs.help.what') }}</p>
    <dl class="mb-4 grid max-w-2xl grid-cols-2 gap-2 text-sm">
        <div class="card !p-3"><dt class="text-gray-600">{{ __('set_offs.they_owe') }}</dt><dd class="text-lg font-semibold">{{ Money::show($open['owed']) }}</dd></div>
        @unless ($unseen && $owe < 1)<div class="card !p-3"><dt class="text-gray-600">{{ __('set_offs.we_owe') }}</dt><dd class="text-lg font-semibold">{{ Money::show($owe) }}</dd></div>@endunless
    </dl>
    @if ($unseen)<p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('supplier_payments.owed_unseen', ['party' => $party->name]) }}</p>@endif
    @if (! $possible && ($open['owed'] < 1 || ! $unseen))
        <p class="card max-w-2xl text-sm text-gray-700">{{ __($open['owed'] < 1 ? 'set_offs.none.they' : 'set_offs.none.we', ['name' => $party->name]) }}</p>
    @elseif ($possible)
        <form method="POST" action="{{ route('panel.set_offs.store') }}" class="max-w-2xl space-y-4" novalidate data-set-off data-owed="{{ $open['owed'] }}">
            @csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="party_id" value="{{ $party->getKey() }}">
            @foreach (['form_key', 'party', 'party_id', 'loans'] as $bag)@error($bag)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            <section class="card space-y-3">
                <p class="text-sm">{{ __('set_offs.help.proposal', ['sum' => Money::show($proposal['total'])]) }}</p>
                @if ($open['goods'] > 0)<x-form.number name="goods" :label="__('set_offs.fields.goods')" :value="$taka($proposal['goods'])" :help="__('set_offs.help.left', ['sum' => Money::show($open['goods'])])" class="text-lg" data-part />@endif
                @foreach ($open['loans'] as $loan)
                    <x-form.number :name="'loans['.$loan['operation_id'].']'" :label="__('set_offs.fields.loan').': '.$loan['label']" :value="$taka($proposal['loans'][$loan['operation_id']] ?? 0)" :help="__('set_offs.help.left', ['sum' => Money::show($loan['left'])])" class="text-lg" data-part />
                @endforeach
                @if ($open['goods'] < 1)@error('goods')<p class="error" role="alert">{{ $message }}</p>@enderror @endif
                <p class="hidden text-sm font-semibold" data-left data-over="{{ __('set_offs.too_much') }}" data-word="{{ __('set_offs.left_after') }}" aria-live="polite"></p>
            </section>
            <section class="card grid gap-3 sm:grid-cols-2">
                <x-form.date name="done_on" :label="__('set_offs.fields.done_on')" :value="$today" :max="$today" required />
                <x-form.text name="note" :label="__('set_offs.fields.note')" maxlength="300" />
            </section>
            <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('set_offs.save') }}</button>
        </form>
        <script>
            (() => {
                const form = document.querySelector('[data-set-off]'), out = form?.querySelector('[data-left]');
                if (!out) return;
                const n = (el) => parseFloat(el.value.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
                const show = () => {
                    const left = parseInt(form.dataset.owed, 10) / 100 - [...form.querySelectorAll('[data-part]')].reduce((s, el) => s + n(el), 0);
                    out.classList.remove('hidden');
                    out.classList.toggle('text-red-700', left < -0.001);
                    out.textContent = left < -0.001 ? out.dataset.over : out.dataset.word + ': ৳' + left.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2});
                };
                form.addEventListener('input', show); show();
            })();
        </script>
    @endif
</x-layouts.panel>
