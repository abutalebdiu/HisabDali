{{-- M67.04 What shops paid today, all on one page. Works without javascript; the script shows the sum. Needs $shops, $dues, $today, $accounts, $cash, $formKey. Written by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('bake_supplies.money.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('bake_supplies.money.title') }}</h1>
    @include('bake_supplies::partials.nav', ['at' => 'money'])
    @if ($shops->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('bake_supplies.money.none') }}</p>@else
        <form method="POST" action="{{ route('panel.bake_supplies.money.store') }}" class="max-w-2xl space-y-4" novalidate data-money>@csrf
            <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $formKey }}">
            @include('bake_orders::partials.errors')
            <ul class="card divide-y divide-gray-100 !py-1">@foreach ($shops as $id => $o)<li class="grid grid-cols-2 items-center gap-3 py-3"><label for="paid_{{ $id }}"><span class="block font-semibold">{{ $o->label() }}</span><span class="block text-sm text-gray-600">{{ __('bake_supplies.columns.owed') }} {{ Money::show($dues[$id]['ask']) }}</span>@if ($dues[$id]['over'] > 0)<span class="block text-xs text-red-700">{{ __('bake_supplies.over', ['n' => Display::number($dues[$id]['over'])]) }}</span>@endif</label><x-form.number :name="'paid['.$id.']'" :id="'paid_'.$id" :decimals="2" class="!py-3 text-right text-lg" data-paid /></li>@endforeach</ul>
            <section class="card grid grid-cols-2 gap-3"><x-form.select name="account_id" :label="__('bake_supplies.fields.account_id')" :options="$accounts" :value="$cash" /><x-form.date name="day" :label="__('bake_supplies.fields.day')" :value="$today" :max="$today" required /></section>
            <p class="hidden text-xl font-semibold" data-total data-word="{{ __('bake_supplies.total') }}" aria-live="polite"></p>
            <button type="submit" class="btn-primary w-full justify-center !py-3 sm:w-auto">{{ __('bake_supplies.money.save') }}</button>
        </form>
        <script>
            (() => {
                const box = document.querySelector('[data-money]'), out = box.querySelector('[data-total]');
                const n = (i) => parseFloat(i.value.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
                const show = () => { let sum = 0; box.querySelectorAll('[data-paid]').forEach((i) => sum += n(i)); out.classList.toggle('hidden', sum <= 0); out.textContent = out.dataset.word + ': ৳' + sum.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2}); };
                box.addEventListener('input', show); show();
            })();
        </script>
    @endif
</x-layouts.panel>
