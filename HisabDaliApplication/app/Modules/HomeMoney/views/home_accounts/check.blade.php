{{-- M52.05 "মিলিয়ে দেখুন": what is really there, the difference, and writing it on wish. Needs $account, $book, $seen (null = nothing typed yet), $headings, $usual, $cash. Added by hand (batch 32). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('home_accounts.check.'.$k, $v);
    $gap = $seen === null ? 0 : $seen['actual'] - $seen['book'];
@endphp
<x-layouts.panel :title="$w('title')">
    <a href="{{ route('panel.home_accounts.show', $account) }}" class="btn-link !px-0 text-sm">← {{ $account->label() }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $w('title') }}: {{ $account->label() }}</h1>
    <section class="card mb-4 max-w-2xl">
        <p class="text-sm text-gray-500">{{ $w('book') }}</p><p class="text-2xl font-semibold">{{ Money::signed($book) }}</p>
        <form method="POST" action="{{ route('panel.home_accounts.check.save', $account) }}" class="mt-4 space-y-3" novalidate>@csrf
            <x-form.number name="actual" :label="$w($cash ? 'actual_cash' : 'actual')" :value="$seen === null ? null : preg_replace('/\.00$/', '', Money::toTaka($seen['actual']))" required />
            <button type="submit" class="btn-primary">{{ $w('look') }}</button>
        </form>
    </section>
    @if ($seen !== null && $gap === 0)
        <p class="alert-success max-w-2xl">{{ $w('same') }}</p>
    @elseif ($seen !== null)
        <section class="card max-w-2xl !border-amber-200">
            <h2 class="font-semibold">{{ $w($gap < 0 ? 'less' : 'more', ['amount' => Money::show(abs($gap))]) }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ $w($gap < 0 ? 'less_text' : 'more_text') }}</p>
            <p class="mt-3 flex flex-wrap gap-2"><a href="{{ route('panel.home_money.create', ['kind' => $gap < 0 ? 'expense' : 'income', 'account' => $account->getKey()]) }}" class="btn-secondary">{{ $w('remember') }}</a></p>
            <form method="POST" action="{{ route('panel.home_accounts.check.save', $account) }}" class="mt-4 space-y-3 border-t border-gray-100 pt-4" novalidate>@csrf
                <input type="hidden" name="write" value="1"><input type="hidden" name="actual" value="{{ Money::toTaka($seen['actual']) }}"><input type="hidden" name="seen" value="{{ $seen['book'] }}">
                @if (! $cash)
                    <x-form.select name="heading" :label="__('home_money.fields.heading')" :value="$usual" :options="$headings" />
                    <x-form.text name="words" :label="__('home_money.fields.words')" maxlength="300" />
                @endif
                <p class="text-sm text-gray-600">{{ $w($cash ? 'write_cash' : 'write_text') }}</p>
                <button type="submit" class="btn-primary">{{ $w('write') }}</button>
            </form>
        </section>
    @endif
</x-layouts.panel>
