{{-- M81.11 Income and dues of a provider (/panel/service_money). Needs $month, $figures, $services, $owed, $balance, $online, $troubled, $may, $settings, $accounts, $usual. Added by hand (batch 23). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $name = fn ($m) => Display::digits($m->locale(app()->getLocale())->translatedFormat('F Y'));
    $now = $month->isSameMonth(now('Asia/Dhaka'));
@endphp
<x-layouts.panel :title="__('service_books.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('service_books.title') }}</h1>
    @include('service_books::partials.nav', ['at' => 'money'])
    @foreach (array_unique($errors->all()) as $message)<p class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@endforeach

    @if ($troubled->isNotEmpty())
        <section class="card mb-4 border-amber-300 bg-amber-50 text-sm">
            <h2 class="font-semibold text-amber-900">{{ __('service_books.trouble.title') }}</h2>
            <p class="mt-1 text-amber-900">{{ __('service_books.trouble.note') }}</p>
            <p class="mt-2 flex flex-wrap gap-2">@foreach ($troubled as $book)<a href="{{ route('panel.service_bookings.show', $book->booking->number) }}#books" class="btn-secondary font-mono">{{ $book->booking->number }}</a>@endforeach</p>
        </section>
    @endif

    <div class="mb-3 flex items-center justify-between gap-2">
        <a href="{{ route('panel.service_money.index', ['month' => $month->subMonth()->format('Y-m')]) }}" class="btn-secondary h-11">← {{ __('service_books.money.before') }}</a>
        <h2 class="text-center text-base font-semibold">{{ $name($month) }}</h2>
        @if ($now)<span class="w-20"></span>@else<a href="{{ route('panel.service_money.index', ['month' => $month->addMonth()->format('Y-m')]) }}" class="btn-secondary h-11">{{ __('service_books.money.after') }} →</a>@endif
    </div>

    <dl class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="card !p-4"><dt class="text-xs text-gray-600">{{ __('service_books.money.jobs') }}</dt><dd class="text-xl font-semibold">{{ Display::number($figures['jobs']) }}</dd>@if ($figures['cancels'] > 0)<dd class="text-xs text-gray-600">{{ __('service_books.money.cancels', ['count' => Display::number($figures['cancels'])]) }}</dd>@endif</div>
        <div class="card !p-4"><dt class="text-xs text-gray-600">{{ __('service_books.money.stays') }}</dt><dd class="text-xl font-semibold break-words">@if ($figures['stays'] < 0)− @endif{{ Money::show($figures['stays']) }}</dd></div>
        <div class="card !p-4"><dt class="text-xs text-gray-600">{{ __('service_books.money.taken') }}</dt><dd class="text-xl font-semibold break-words">{{ Money::show($figures['taken_all']) }}</dd></div>
        <div class="card !p-4"><dt class="text-xs text-gray-600">{{ __('service_books.money.owed_now') }}</dt><dd @class(['text-xl font-semibold break-words', 'text-amber-800' => $owed['paisa'] > 0])>{{ Money::show($owed['paisa']) }}</dd></div>
    </dl>

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card">
            <h2 class="mb-2 font-semibold">{{ __('service_books.money.month_title', ['month' => $name($month)]) }}</h2>
            @include('service_books::partials.figures')
            @if ($figures['taken'] !== [])
                <h3 class="mt-4 text-sm font-medium">{{ __('service_books.money.taken_how') }}</h3>
                <dl class="mt-1 text-sm">@foreach ($figures['taken'] as $method => $paisa)<div class="flex justify-between gap-3 py-1"><dt class="text-gray-600">{{ __('service_books.methods.'.$method) }}</dt><dd>{{ Money::show($paisa) }}</dd></div>@endforeach</dl>
            @endif
            <p class="mt-4"><a href="{{ route('panel.service_money.print', ['month' => $month->format('Y-m')]) }}" class="btn-secondary">{{ __('service_books.money.print') }}</a></p>
        </section>

        <section class="card">
            <h2 class="mb-2 font-semibold">{{ __('service_books.money.owed_title') }}</h2>
            @if ($owed['count'] === 0)<p class="text-sm text-gray-600">{{ __('service_books.money.owed_none') }}</p>@else @include('service_books::partials.owed', ['links' => Access::allows('commerce.service.booking.view')]) @endif
        </section>

        <section class="card">
            <h2 class="mb-2 font-semibold">{{ __('service_books.money.by_service') }}</h2>
            @if ($services->isEmpty())<p class="text-sm text-gray-600">{{ __('service_books.money.none') }}</p>@else @include('service_books::partials.services') @endif
        </section>

        <section class="card text-sm">
            <h2 class="mb-2 font-semibold">{{ __('service_books.money.hisabdali') }}</h2>
            <p class="text-base font-medium">{{ __('service_books.money.balance.'.($balance > 0 ? 'due' : ($balance < 0 ? 'ahead' : 'none')), ['amount' => Money::show($balance)]) }}</p>
            <p class="mt-1 text-gray-600">{{ __('service_books.money.balance_note') }}</p>
            <p class="mt-3"><a href="{{ route('panel.seller_dues.index') }}" class="btn-secondary">{{ __('service_books.money.to_dues') }}</a></p>
            @if ($online > 0)<p class="mt-4 border-t border-gray-100 pt-3"><span class="font-medium">{{ __('service_books.money.online', ['amount' => Money::show($online)]) }}</span> <span class="text-gray-600">{{ __('service_books.money.online_note') }}</span></p>@endif
        </section>
    </div>

    <section class="card mt-4" id="books">
        <h2 class="font-semibold">{{ __('service_books.settings.title') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ __('service_books.settings.'.($settings['auto'] ? 'on_now' : 'off_now')) }}</p>
        @if ($may)
            <details class="mt-3" @if ($errors->hasAny(['auto', 'account_cash', 'account_bkash', 'account_nagad'])) open @endif>
                <summary class="cursor-pointer text-sm font-medium">{{ __('service_books.settings.change') }}</summary>
                <form method="POST" action="{{ route('panel.service_money.settings') }}" class="mt-3 max-w-xl space-y-4" novalidate>
                    @csrf @method('PUT')
                    <x-form.checkbox name="auto" :label="__('service_books.settings.auto')" :checked="$settings['auto']" />
                    <p class="text-sm text-gray-600">{{ __('service_books.settings.auto_note') }}</p>
                    @foreach ($usual as $method => $account)<x-form.select :name="'account_'.$method" :label="__('service_books.settings.accounts.'.$method)" :options="$accounts" :value="$account" required />@endforeach
                    <p class="text-sm text-gray-600">{{ __('service_books.settings.online_note') }}</p>
                    <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
                </form>
            </details>
        @endif
    </section>
</x-layouts.panel>
