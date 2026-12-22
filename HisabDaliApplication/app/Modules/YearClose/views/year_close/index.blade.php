{{-- M13.20 The fiscal years (/panel/year_close). Needs $years, $month, $fixed, $history. Added by hand (batch 21). --}}
@php use App\Support\Display; use Illuminate\Support\Carbon; @endphp
<x-layouts.panel :title="__('year_close.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('year_close.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('year_close.intro') }}</p>

    <ul class="grid gap-3 sm:grid-cols-2">
        @foreach ($years as $year)
            <li>
                <a href="{{ route('panel.year_close.show', $year['starts_on']) }}" @class(['card !p-4 block hover:border-emerald-300', 'border-amber-300' => $year['state'] === 'next'])>
                    <span class="flex items-start justify-between gap-2"><span class="font-semibold">{{ __('year_close.year', ['year' => Display::digits($year['name'])]) }}</span>@include('year_close::year_close._state', ['state' => $year['state']])</span>
                    <span class="mt-0.5 block text-sm text-gray-600">{{ __('year_close.range', ['from' => Display::date(Carbon::parse($year['starts_on'])), 'to' => Display::date(Carbon::parse($year['ends_on']))]) }}</span>
                    <span class="mt-1 block text-sm">@include('year_close::year_close._profit', ['paisa' => $year['profit']])</span>
                    @if ($year['close'])<span class="mt-1 block text-xs text-gray-500">{{ __('year_close.closed_on', ['date' => Display::date($year['close']->closed_at->timezone('Asia/Dhaka'))]) }}</span>@endif
                    @if ($year['state'] === 'next')<span class="btn-link !px-0 mt-1 inline-block text-sm">{{ __('year_close.close_now') }} →</span>@endif
                </a>
            </li>
        @endforeach
    </ul>

    <section class="card mt-5 max-w-xl" aria-labelledby="start-title">
        <h2 id="start-title" class="font-semibold">{{ __('year_close.start.title') }}</h2>
        @if ($fixed)
            <p class="mt-1 text-sm text-gray-600">{{ __('year_close.start.fixed', ['month' => __('year_close.months.'.$month)]) }}</p>
        @else
            <p class="mt-1 text-sm text-gray-600">{{ __('year_close.start.help') }}</p>
            @allowed('core.ledger.year.close')
                <form method="POST" action="{{ route('panel.year_close.month') }}" class="mt-3 flex flex-wrap items-end gap-2">
                    @csrf @method('PUT')
                    <div>
                        <label for="month" class="label">{{ __('year_close.fields.month') }}</label>
                        <select id="month" name="month" class="input w-auto">
                            @foreach (__('year_close.months') as $n => $label)<option value="{{ $n }}" @selected((int) old('month', $month) === $n)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn-secondary">{{ __('year_close.start.save') }}</button>
                </form>
            @else
                <p class="mt-1 text-sm font-medium">{{ __('year_close.months.'.$month) }}</p>
            @endallowed
        @endif
        @error('month')<p class="error" role="alert">{{ $message }}</p>@enderror
    </section>

    @if ($history->isNotEmpty())
        <section class="card mt-5" aria-labelledby="history-title">
            <h2 id="history-title" class="mb-1 font-semibold">{{ __('year_close.history.title') }}</h2>
            <ul>@foreach ($history as $row)@include('year_close::year_close._history')@endforeach</ul>
        </section>
    @endif
</x-layouts.panel>
