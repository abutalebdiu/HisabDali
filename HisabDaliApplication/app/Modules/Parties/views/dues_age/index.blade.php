{{--
    M10.06 Dues age "বাকির বয়স" (SRS R1 Part 7 §7.2, BR-M10.06-03).
    Written by hand (a report, no CRUD table). Customers who owe on 1100
    as of a date, split 0–30, 31–60, 61–90 and over 90 days, oldest first,
    with the late mark (MSG-M10.06-02) and the over-limit mark. Phone: one
    card per party; wider screens: a table. Read only.
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Parties\Support\DuesAge;
    use App\Support\Display;
    $rows = $list['rows'];
    $totals = $list['totals'];
@endphp

<x-layouts.panel :title="__('parties.dues_age.title')">
    <a href="{{ route('panel.parties.index') }}" class="btn-link !px-0">← {{ __('parties.back') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1">{{ __('parties.dues_age.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('parties.dues_age.intro') }}</p>

    <form method="GET" action="{{ route('panel.parties.dues_age') }}" class="card !p-4 mb-4 grid gap-3 sm:grid-cols-4 items-end">
        <x-form.text type="date" name="as_of" :label="__('parties.dues_age.as_of')" :value="$asOf" :max="$today" />
        <x-form.text name="q" :label="__('ui.search')" :value="$q" maxlength="50" :placeholder="__('parties.search_placeholder')" />
        <fieldset class="sm:col-span-2">
            <legend class="label">{{ __('parties.dues_age.bucket') }}</legend>
            <div class="flex flex-wrap gap-2">
                @foreach (DuesAge::BUCKETS as $b)
                    <label class="inline-flex items-center gap-1.5 text-sm">
                        <input type="checkbox" name="bucket[]" value="{{ $b }}" class="h-4 w-4 rounded border-gray-300 text-emerald-600" @checked(in_array($b, $buckets, true))>
                        {{ __('parties.dues_age.buckets.'.$b) }}
                    </label>
                @endforeach
            </div>
        </fieldset>
        <div class="sm:col-span-4 flex gap-2">
            <button class="btn-primary">{{ __('parties.dues_age.show') }}</button>
            <a href="{{ route('panel.parties.dues_age') }}" class="btn-secondary">{{ __('ui.clear') }}</a>
        </div>
    </form>

    {{-- Totals per age --}}
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 mb-4">
        <div class="card !p-4 col-span-2 sm:col-span-1">
            <p class="text-xs text-gray-500">{{ __('parties.dues_age.total') }}</p>
            <p class="text-lg font-semibold text-emerald-700">{{ Money::show($totals['due']) }}</p>
            <p class="text-xs text-gray-500">{{ __('parties.dues_age.parties', ['count' => Display::number($totals['parties'])]) }} · {{ __('parties.dues_age.late_count', ['count' => Display::number($totals['late'])]) }}</p>
        </div>
        @foreach (DuesAge::BUCKETS as $b)
            <div class="card !p-4">
                <p class="text-xs text-gray-500">{{ __('parties.dues_age.buckets.'.$b) }}</p>
                <p @class(['text-lg font-semibold', 'text-red-700' => $b === 'over_90'])>{{ Money::show($totals[$b]) }}</p>
            </div>
        @endforeach
    </div>

    @if ($rows === [])
        <p class="card text-gray-600">{{ __('parties.dues_age.none') }}</p>
    @else
        {{-- Phone --}}
        <ul class="space-y-2 sm:hidden">
            @foreach ($rows as $r)
                <li>
                    <a href="{{ route('panel.parties.show', $r['party_id']) }}" class="card !p-4 block">
                        <span class="flex items-start justify-between gap-2">
                            <span class="font-medium">{{ $r['party_name'] }}</span>
                            <span class="font-semibold text-emerald-700">{{ Money::show($r['due']) }}</span>
                        </span>
                        <span class="mt-1 block text-xs text-gray-600">
                            {{ __('parties.credit.age', ['days' => Display::number($r['oldest_age'] ?? 0)]) }}
                            @if ($r['late']) · <span class="text-red-700 font-medium">{{ __('parties.dues_age.late') }}</span>@endif
                            @if ($r['over']) · <span class="text-amber-700 font-medium">{{ __('parties.dues_age.over') }}</span>@endif
                        </span>
                        <span class="mt-2 grid grid-cols-4 gap-1 text-xs text-center">
                            @foreach (DuesAge::BUCKETS as $b)
                                <span class="rounded bg-gray-50 p-1"><span class="block text-gray-500">{{ __('parties.dues_age.short.'.$b) }}</span>{{ $r['buckets'][$b] > 0 ? Money::show($r['buckets'][$b]) : '—' }}</span>
                            @endforeach
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>

        {{-- Wider screens --}}
        <div class="card overflow-x-auto p-0 hidden sm:block">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('parties.dues_age.party') }}</th>
                        <th class="text-right">{{ __('parties.dues_age.due') }}</th>
                        @foreach (DuesAge::BUCKETS as $b)
                            <th class="text-right">{{ __('parties.dues_age.buckets.'.$b) }}</th>
                        @endforeach
                        <th>{{ __('parties.dues_age.oldest') }}</th>
                        <th>{{ __('parties.fields.credit_days') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr>
                            <td><a href="{{ route('panel.parties.show', $r['party_id']) }}" class="font-medium hover:underline">{{ $r['party_name'] }}</a>
                                @if ($r['over'])<span class="block text-xs text-amber-700">{{ __('parties.dues_age.over') }}</span>@endif</td>
                            <td class="text-right font-semibold">{{ Money::show($r['due']) }}</td>
                            @foreach (DuesAge::BUCKETS as $b)
                                <td class="text-right">{{ $r['buckets'][$b] > 0 ? Money::show($r['buckets'][$b]) : '—' }}</td>
                            @endforeach
                            <td @class(['whitespace-nowrap', 'text-red-700 font-medium' => $r['late']])>
                                {{ $r['oldest'] ? Display::date(\Illuminate\Support\Carbon::parse($r['oldest'])) : '—' }}
                                <span class="block text-xs">{{ __('parties.credit.age', ['days' => Display::number($r['oldest_age'] ?? 0)]) }}@if ($r['late']) · {{ __('parties.dues_age.late') }}@endif</span>
                            </td>
                            <td>{{ $r['credit_days'] === null ? '—' : __('parties.credit.days', ['days' => Display::number($r['credit_days'])]) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.panel>
