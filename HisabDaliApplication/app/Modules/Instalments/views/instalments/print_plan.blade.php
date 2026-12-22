{{-- M13.10 One plan on paper: what was bought, what it costs and every instalment. Added by hand (batch 21). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
@include('instalments::partials.paper', ['title' => $plan->code])
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-3xl p-4 sm:p-8">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden">
            <a href="{{ route('panel.instalments.show', $plan) }}" class="btn-link !px-0 text-sm">← {{ $plan->code }}</a>
            <button type="button" class="btn-primary" onclick="window.print()">{{ __('instalments.print') }}</button>
        </div>
        <header class="mb-4 border-b border-gray-300 pb-3"><p class="text-lg font-semibold">{{ $business->name }}</p><p class="text-sm text-gray-600">{{ __('instalments.title') }} · {{ $plan->code }} · {{ __('instalments.printed', ['date' => Display::date(\Carbon\CarbonImmutable::parse($today))]) }}</p></header>
        <dl class="mb-4 grid grid-cols-2 gap-2 text-sm sm:grid-cols-3">
            @foreach ([['thing', $plan->asset->name], ['seller', $plan->party->name], ['bought_on', Display::date($plan->bought_on)], [$plan->is_opening ? 'price_opening' : 'price', Money::show($plan->price_paisa)], ['down', Money::show($plan->down_paisa)], ['over', Money::show($plan->charge_paisa - $plan->rebate_paisa)], ['paid', Money::show($money['paid'])], ['left', Money::show($money['left'])]] as [$key, $value])
                <div><dt class="text-xs text-gray-500">{{ __('instalments.show.'.$key) }}</dt><dd class="font-medium">{{ $value }}</dd></div>
            @endforeach
        </dl>
        @include('instalments::partials.rows', ['plain' => true])
    </main>
</body>
</html>
