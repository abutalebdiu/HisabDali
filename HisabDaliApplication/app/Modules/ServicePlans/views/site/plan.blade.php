{{-- M81.16 One package and the request (/services/plans/{id}). The number of units is asked first (GET), so the price stands there before anything is sent; works without javascript. Needs $plan, $n, $total, $addresses, $saved, $months, $taking, $office (a place), $district, $upazila, $line, $formKey. Added by hand (batch 48). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServicePlans\Support\ContractRules; use App\Modules\ServicePlans\Support\Contracts; use App\Support\Display; use App\Support\Site\SampleCatalog as C;
    $y = fn (string $key, array $fill = []) => __('service_contracts.'.$key, $fill); $box = 'mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm'; $self = route('services.plan', $plan->getKey()); $user = auth()->user();
@endphp
<x-layouts.market :title="$plan->name" active="services">
    <div class="mx-auto max-w-3xl">
        <nav class="text-sm text-gray-500"><a href="{{ route('services.show', $plan->item->slug) }}" class="hover:text-teal-700">← {{ $plan->item->label() }}</a></nav>
        <h1 class="mt-2 text-2xl font-bold text-gray-900">{{ $plan->name }}</h1>
        <p class="mt-1 text-sm text-gray-600"><a href="{{ route('services.provider', $plan->provider->slug) }}" class="font-medium text-teal-700 hover:underline">{{ $y('plan.by', ['name' => $plan->provider->name]) }}</a> · {{ $plan->serviceLabel() }}</p>
        @foreach (array_unique($errors->all()) as $message)<p class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ $message }}</p>@endforeach

        <section class="{{ $box }}">
            <h2 class="mb-3 font-semibold text-gray-900">{{ $y('terms.title') }}</h2>
            @include('service_plans::partials.terms', ['terms' => Contracts::terms($plan)])
        </section>

        <section class="{{ $box }}">
            <form method="GET" action="{{ $self }}#ask" class="flex flex-wrap items-end gap-3">
                @if ($office)<input type="hidden" name="for" value="{{ $office->getKey() }}">@elseif ($saved)<input type="hidden" name="saved" value="{{ $saved }}">@endif
                <div class="w-32"><label for="count" class="label">{{ $y('plan.how_many') }}</label><input type="text" id="count" name="n" value="{{ Display::number($n) }}" inputmode="numeric" maxlength="3" class="input h-12"></div>
                <button type="submit" class="inline-flex h-12 items-center rounded-xl border border-teal-600 px-5 font-semibold text-teal-700 hover:bg-teal-50">{{ $y('plan.count') }}</button>
            </form>
            <p class="mt-3 text-gray-900">{{ Money::show($plan->unitPaisa($n)) }} × {{ Display::number($n) }} = <b class="text-xl">{{ Money::show($total) }}</b></p>
            <p class="text-sm text-gray-600">{{ $y('terms.per_visit', ['sum' => Money::show($plan->perVisit($n))]) }}@if ($plan->tier_from) · {{ $y('terms.tier', ['n' => Display::number($plan->tier_from), 'sum' => Money::show($plan->tier_paisa)]) }}@endif</p>
        </section>

        @if (! $taking)<p class="mt-5 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $y('plan.shut') }}</p>
        @else
            <form method="POST" action="{{ route('services.plan.ask', $plan->getKey()) }}" class="{{ $box }}" id="ask" novalidate>
                @csrf
                <input type="hidden" name="n" value="{{ $n }}"><input type="hidden" name="seen" value="{{ $total }}"><input type="hidden" name="form_key" value="{{ $formKey }}">
                <fieldset><legend class="font-semibold text-gray-900">{{ $y('fields.units') }}</legend>
                    <p class="text-sm text-gray-600">{{ $y('plan.which') }}</p>
                    <div class="mt-2 grid gap-3 sm:grid-cols-2">@for ($i = 0; $i < $n; $i++)<x-form.text :name="'units['.$i.']'" :label="$y('unit_no', ['n' => Display::number($i + 1)])" maxlength="120" />@endfor</div>
                </fieldset>
                <h2 class="mt-5 font-semibold text-gray-900">{{ $y('plan.where') }}</h2>
                @include('service_offices::partials.book_for', ['choices' => ['n' => $n]])
                @if ($addresses->isNotEmpty() && ! $office)
                    <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-gray-600">{{ $y('plan.saved') }}: @foreach ($addresses as $a)<a href="{{ $self.'?'.http_build_query(['n' => $n, 'saved' => $a['id']]) }}#ask" @class(['inline-flex min-h-10 items-center rounded-full border px-4 py-1.5', 'border-teal-600 bg-teal-50 font-semibold text-teal-900' => $saved === $a['id'], 'border-gray-300 text-gray-700' => $saved !== $a['id']])>{{ C::t($a['label']) }}: {{ W::place($a['district'], $a['upazila']) }}</a>@endforeach</p>
                @endif
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    @unless ($office)
                    <div><label for="district" class="label">{{ $y('fields.district') }}</label>@include('site.partials.location-select', ['id' => 'district', 'selected' => old('district', $district), 'required' => true, 'placeholder' => __('market.post.choose'), 'class' => 'input h-12'])</div>
                    <div><label for="upazila" class="label">{{ $y('fields.upazila') }}</label>@include('site.partials.upazila-select', ['id' => 'upazila', 'districtId' => 'district', 'required' => true, 'selected' => old('upazila', $upazila), 'class' => 'input h-12'])</div>
                    <x-form.textarea name="address" :label="$y('fields.address')" :value="$line" required maxlength="300" />
                    @endunless
                    <x-form.select name="wish_month" :label="$y('fields.wish_month')" :options="$months" :value="array_key_first($months)" required />
                    <x-form.textarea name="words" :label="$y('fields.words')" maxlength="500" />
                </div>
                <div class="mt-5 rounded-xl bg-gray-50 p-4"><h2 class="mb-2 font-semibold text-gray-900">{{ $y('text.title') }}</h2>@include('service_plans::partials.text')
                    <label class="mt-3 flex items-start gap-3 text-sm font-medium text-gray-900"><input type="checkbox" name="agree" value="1" @checked(old('agree')) required class="mt-0.5 h-5 w-5 accent-teal-600"> {{ $y('plan.agree') }}</label></div>
                @if ($user)<button type="submit" class="mt-4 inline-flex h-12 w-full items-center justify-center rounded-xl bg-teal-600 px-6 font-semibold text-white hover:bg-teal-700 sm:w-auto">{{ $y('plan.send') }}</button>
                @else<a href="{{ route('login') }}" class="mt-4 inline-flex h-12 w-full items-center justify-center rounded-xl bg-teal-600 px-6 font-semibold text-white hover:bg-teal-700 sm:w-auto">{{ $y('plan.login') }}</a>@endif
                <p class="mt-2 text-sm text-gray-600">{{ $y('plan.send_note') }}</p>
            </form>
        @endif
    </div>
</x-layouts.market>
