{{-- M62.02 Change an order: days, charge, model, measurements, how many. Needs $order, $billed. Added by hand (batch 37). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\TailorMeasures\Support\Figures; use App\Support\Access\Access;
    $write = Access::allowsAll(['commerce.tailoring.measure.view', 'commerce.tailoring.measure.manage']); $t = fn (string $f) => __('tailor_orders.fields.'.$f);
@endphp
<x-layouts.panel :title="__('tailor_orders.change', ['n' => $order->number()])">
    <a href="{{ route('panel.tailor_orders.show', $order) }}" class="btn-link !px-0">← {{ __('tailor_orders.one', ['n' => $order->number()]) }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('tailor_orders.change', ['n' => $order->number()]) }} · {{ $order->name() }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __($billed ? 'tailor_orders.form.change_billed' : 'tailor_orders.form.change_help') }}</p>
    <form method="POST" action="{{ route('panel.tailor_orders.update', $order) }}" class="max-w-3xl space-y-4" novalidate>@csrf @method('PUT')
        @error('lines')<p class="error">{{ $message }}</p>@enderror
        @foreach ($order->lines as $line)
            @php $at = 'lines['.$line->getKey().']'; $typed = Figures::typed($line->figures); @endphp
            <section class="card"><h2 class="font-semibold">{{ $line->label() }}</h2>
                <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number :name="$at.'[pieces]'" :label="$t('pieces')" :value="$line->pieces" :decimals="0" /><x-form.number :name="$at.'[price]'" :label="$t('price')" :value="rtrim(rtrim(Money::toTaka($line->price_paisa), '0'), '.')" /></div>
                <div class="mt-2 grid gap-2 sm:grid-cols-2"><x-form.text :name="$at.'[model]'" :label="$t('model')" :value="$line->model" maxlength="300" /><x-form.text :name="$at.'[cloth_words]'" :label="$t('cloth_words')" :value="$line->cloth_words" maxlength="200" /></div>
                <x-form.checkbox :name="$at.'[swatch]'" :label="$t('swatch')" :checked="$line->swatch" />
                @if ($write && $line->garment)<fieldset class="mt-2"><legend class="label">{{ $t('figures') }}</legend><div class="grid grid-cols-3 gap-2 sm:grid-cols-4">@foreach ($line->garment->places() as $key => $word)<x-form.text :name="$at.'[figures]['.$key.']'" :label="$word" :value="$typed[$key] ?? null" inputmode="decimal" maxlength="12" />@endforeach</div>
                    <div class="mt-2"><x-form.text :name="$at.'[sit]'" :label="$t('sit')" :value="$line->figures['sit'] ?? null" maxlength="100" /></div></fieldset>@endif
            </section>
        @endforeach
        <section class="card">@include('tailor_orders::partials.when')</section>
        <button type="submit" class="btn-primary !py-3">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
