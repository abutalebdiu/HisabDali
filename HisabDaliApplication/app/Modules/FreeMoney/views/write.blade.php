{{-- M47.03 A fee, something bought, a count or the opening of a wallet. Needs what FreeWalletController::write() gives. Added by hand (batch 29). --}}
@php use App\Modules\FreeProjects\Support\Fx; use App\Support\Display; $foreign = $wallet->currency !== Fx::TAKA; @endphp
<x-layouts.panel :title="__('free_money.write.titles.'.$kind)">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_wallets.show', $wallet) }}" class="btn-link !px-0">← {{ $wallet->label() }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_money.write.titles.'.$kind) }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('free_money.write.helps.'.$kind) }}</p>
    <form method="POST" action="{{ route('panel.free_wallets.book', [$wallet, $kind]) }}" class="card max-w-2xl space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        @foreach (['form', 'form_key'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        @if ($kind !== 'opening')<p class="text-sm">{{ __('free_money.write.books_say', ['amount' => Fx::showFull($balance['minor'] - $onWay, $wallet->currency)]) }}</p>@endif
        <div class="grid gap-3 sm:grid-cols-2">
            <x-form.number name="amount" :label="__('free_money.write.amounts.'.$kind).' ('.$wallet->currency.')'" class="text-lg" required />
            @if ($kind !== 'correction')<x-form.date name="day" :label="__('free_money.fields.day')" :value="$today" :max="$today" required />@endif
            @if ($foreign && in_array($kind, ['correction', 'opening'], true))
                <x-form.number name="rate" :label="__('free_money.fields.rate')" :decimals="4" :value="$kind === 'opening' ? $last['rate'] ?? null : null" :help="trim(($kind === 'correction' ? __('free_money.write.rate_more') : '').' '.($last ? __('free_money.write.rate_help', ['rate' => Fx::showRate($last['rate'], $wallet->currency), 'day' => Display::date(\Illuminate\Support\Carbon::parse($last['day']))]) : ''))" />
            @endif
            @if ($kind === 'bought')<x-form.select name="account_id" :label="__('free_money.fields.account_id')" :options="$headings" :value="$tools" />@endif
            @if ($projects !== [])<x-form.select name="project_id" :label="__('free_money.fields.project_id')" :options="$projects" />@endif
        </div>
        @if ($kind !== 'opening')<x-form.text name="words" :label="$kind === 'correction' ? __('free_money.fields.why') : __('free_money.fields.words')" maxlength="150" :required="$kind !== 'fee'" />@endif
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('free_money.write.save') }}</button>
    </form>
</x-layouts.panel>
