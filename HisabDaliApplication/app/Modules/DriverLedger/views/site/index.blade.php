{{--
    M38.06 A person who drives for others (/account/driver_accounts): who asks,
    who still has to check the name, and the own account with each. Needs
    $proved, $asks, $waiting, $paused, $live (DriverView), $cards (view id => balance,
    today). Added by hand (batch 24).
--}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Parties\Support\PartyLinks; $box = 'rounded-2xl border border-gray-200 bg-white p-5 shadow-sm'; @endphp
<x-layouts.site :title="__('driver_account.title')">
    @include('site.partials.page-head', ['heading' => __('driver_account.title'), 'intro' => __('driver_account.intro'), 'parent' => [__('account.menu'), route('account.home')]])
    <section class="mx-auto max-w-3xl space-y-5 px-4 py-8">
        @if (session('error'))<p class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert">{{ session('error') }}</p>@endif
        @unless ($proved)<div class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900"><p>{{ __('driver_account.not_proved') }}</p><p class="mt-2"><a href="{{ route('mobile.prove') }}" class="btn-primary">{{ __('driver_account.prove') }}</a></p></div>@endunless

        @foreach ($asks as $view)
            <div class="{{ $box }}">
                <p class="font-semibold text-gray-900">{{ __('driver_account.ask', ['business' => $view->business->name, 'district' => PartyLinks::districtName($view->business), 'name' => $view->party->name]) }}</p>
                <p class="mt-2 text-sm text-gray-600">{{ __('driver_account.ask_help', ['business' => $view->business->name]) }}</p>
                <div class="mt-4 flex flex-wrap gap-3">
                    @foreach (['1' => 'yes', '0' => 'no'] as $value => $key)
                        <form method="POST" action="{{ route('account.driver_accounts.answer', $view->id) }}">@csrf<input type="hidden" name="yes" value="{{ $value }}"><button type="submit" class="{{ $key === 'yes' ? 'btn-primary' : 'btn-secondary' }} h-11 px-6">{{ __('driver_account.'.$key) }}</button></form>
                    @endforeach
                </div>
            </div>
        @endforeach
        @foreach ($waiting as $view)<p class="{{ $box }} text-sm text-gray-700">{{ __('driver_account.waiting', ['business' => $view->business->name]) }}</p>@endforeach

        @foreach ($paused as $view)<p class="{{ $box }} text-sm text-gray-700">{{ __('driver_account.paused', ['business' => $view->business->name]) }}</p>@endforeach

        @foreach ($live as $view)
            @php $card = $cards[(string) $view->id]; @endphp
            <a href="{{ route('account.driver_accounts.show', $view->id) }}" class="{{ $box }} block hover:border-emerald-400">
                <p class="text-lg font-bold text-gray-900">{{ $view->business->name }}</p>
                @include('driver_ledger::partials.balance', ['balance' => $card['balance']])
                @if ($card['today']['due'] > 0)<p class="mt-1 text-sm text-gray-600">{{ __('driver_account.today_due') }} {{ Money::show($card['today']['due']) }} · {{ __('driver_account.today_in') }} {{ Money::show($card['today']['in']) }}</p>@endif
                <p class="mt-3 text-sm font-medium text-emerald-700">{{ __('driver_account.see') }} →</p>
            </a>
        @endforeach

        @if ($proved && $asks->isEmpty() && $waiting->isEmpty() && $paused->isEmpty() && $live->isEmpty())<p class="rounded-2xl border border-dashed border-gray-300 bg-white p-6 text-gray-600">{{ __('driver_account.none') }}</p>@endif
    </section>
</x-layouts.site>
