{{-- M48.02 The collecting sheet: many people, one press. Needs $rows, $words, $accounts, $funds, $today, $key, $saved (key of the sheet just written). Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\MosqueDonations\Support\Subscriptions; use App\Support\Display; $w = fn (string $k, array $v = []) => __('mosque_donations.subs.'.$k, $v); @endphp
<x-layouts.panel :title="$w('sheet_title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mosque_donations.subscriptions.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('sheet_title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ $w('sheet_help') }}</p>
    @foreach ($saved as $sheet)<p class="card mb-3 max-w-3xl"><a href="{{ route('panel.mosque_donations.subscriptions.receipts', $sheet) }}" target="_blank" rel="noopener" class="btn-secondary">{{ $w('sheet_receipts') }}</a></p>@endforeach
    <form method="GET" action="{{ route('panel.mosque_donations.subscriptions.sheet') }}" class="mb-3 flex gap-2" role="search"><input type="search" name="q" value="{{ $words }}" class="input sm:max-w-md" placeholder="{{ $w('search') }}" aria-label="{{ $w('search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ $words !== '' ? __('ui.no_match') : $w('sheet_none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.mosque_donations.subscriptions.collect', array_filter(['q' => $words, 'page' => $rows->currentPage() > 1 ? $rows->currentPage() : null])) }}" class="max-w-3xl space-y-4" novalidate autocomplete="off">
            @csrf <input type="hidden" name="form_key" value="{{ $key }}">
            @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">
                @foreach ($rows as $row)
                    @php $id = (string) $row['party']->getKey(); $sum = Subscriptions::proposed($row); $owed = $row['state']['owed']; @endphp
                    <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3">
                        <span class="min-w-0 flex-1 basis-48"><label for="a_{{ $id }}" class="block text-base font-medium">@if ($row['person']?->number){{ Display::number($row['person']->number) }}. @endif{{ $row['party']->name }}</label><span class="block text-gray-600">{{ Subscriptions::rate($row['now'] ?? $row['plans']->last()) }} · {{ Subscriptions::until($row) }}</span>@if ($owed > 0)<span class="block text-amber-800">{{ $w('not_come', ['sum' => Money::show($owed)]) }}</span>@endif</span>
                        <span class="flex items-center gap-3"><input type="hidden" name="seen[{{ $id }}]" value="{{ $row['state']['paid'] }}">
                            @if ($sum > 0)<label class="flex min-h-11 items-center gap-2 whitespace-nowrap"><input type="checkbox" name="full[{{ $id }}]" value="{{ $sum }}" class="h-6 w-6"> {{ $w($owed > 0 ? 'full' : 'next_one') }} {{ Money::show($sum) }}</label>@endif
                            <input type="text" inputmode="decimal" id="a_{{ $id }}" name="amount[{{ $id }}]" value="{{ Display::number(old('amount.'.$id)) }}" placeholder="৳" @class(['input !w-28 text-lg', 'input-error' => $errors->has('amount.'.$id)])></span>
                        @error('amount.'.$id)<p class="error basis-full">{{ $message }}</p>@enderror
                    </li>
                @endforeach
            </ul>
            <div class="card">@include('mosque_donations::partials.money', ['day' => $today, 'auto' => false])
                @if ($rows->hasPages())<p class="help mt-3">{{ $w('page_hint') }}</p>@endif
                <button type="submit" class="btn-primary mt-4 !px-8 !py-3 text-base">{{ __('mosque_donations.actions.save') }}</button></div>
        </form>
        <div class="mt-3">{{ $rows->links() }}</div>
        <p class="mt-3 text-sm"><a href="{{ route('panel.mosque_donations.subscriptions.paper', array_filter(['q' => $words])) }}" target="_blank" rel="noopener" class="underline">{{ $w('paper') }}</a></p>
    @endif
</x-layouts.panel>
