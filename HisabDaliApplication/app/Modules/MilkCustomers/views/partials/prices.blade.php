{{-- M58.05 Prices from a day on, and the form for a new one. Needs $prices, $action, $own (of one customer), $mayManage, $first (day the form starts with). Added by hand (batch 36). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
@if ($prices->isNotEmpty())
    <ul class="mb-3 divide-y divide-gray-100 text-sm">@foreach ($prices as $p)<li class="flex items-center justify-between gap-3 py-2"><span>{{ __('milk_customers.prices.from', ['day' => Display::date($p->from_on)]) }}: <strong>{{ $p->price_paisa === null ? __('milk_customers.prices.usual') : __('milk_rounds.per_litre', ['sum' => Money::show($p->price_paisa)]) }}</strong></span>
        @if ($mayManage)<form method="POST" action="{{ route('panel.milk_customers.price.drop', $p) }}">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-red-700">{{ __('milk_customers.prices.drop') }}</button></form>@endif</li>@endforeach</ul>
@endif
@if ($mayManage)
    <form method="POST" action="{{ $action }}" class="space-y-3" novalidate>@csrf
        <div class="grid grid-cols-2 gap-3"><x-form.number name="price" :label="__('milk_customers.fields.price')" :decimals="2" /><x-form.date name="from_on" :label="__('milk_customers.fields.from_on')" :value="$first" /></div>
        @if ($own)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="usual" value="1" class="h-5 w-5" @checked(old('usual'))> {{ __('milk_customers.prices.back_to_usual') }}</label>@endif
        <p class="help">{{ __('milk_customers.help.price') }}</p><button type="submit" class="btn-secondary">{{ __('milk_customers.prices.save') }}</button>
    </form>
@endif
