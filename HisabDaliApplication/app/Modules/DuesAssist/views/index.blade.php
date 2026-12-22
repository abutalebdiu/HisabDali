{{-- M36.05 Whom to remind first, with the reasons; those to wait for below. Added by hand (batch 15). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp
<x-layouts.panel :title="__('dues_assist.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('dues_assist.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('dues_assist.intro') }}</p>

    @if ($totals['parties'] === 0)
        <p class="card text-gray-600">{{ __('dues_assist.none') }}</p>
    @else
        <p class="text-sm mb-4">{{ __('dues_assist.total', ['count' => Display::number($totals['parties']), 'amount' => Money::show($totals['due'])]) }}
            <a href="{{ route('panel.parties.reminder_create') }}" class="btn-link">{{ __('dues_assist.many') }}</a></p>
        @foreach (['now' => $now, 'wait' => $wait] as $part => $rows)
            @if ($rows !== [])
                <section class="mb-6">
                    <h2 class="font-semibold mb-2">{{ __('dues_assist.parts.'.$part) }}</h2>
                    <ol class="space-y-2">
                        @foreach ($rows as $row)
                            <li>
                                <a href="{{ route('panel.dues_first.show', $row['party_id']) }}" class="card !p-4 block hover:border-emerald-300">
                                    <span class="flex items-start justify-between gap-3">
                                        <span class="font-medium">@if ($part === 'now'){{ Display::number($loop->iteration) }}. @endif{{ $row['party_name'] }}</span>
                                        <span class="font-semibold whitespace-nowrap">{{ Money::show($row['due']) }}</span>
                                    </span>
                                    <span class="block text-sm text-gray-600 mt-1">{{ implode(' · ', $row['reasons']) }}</span>
                                    @if (! $row['party_mobile'] || $row['opt_out'])<span class="block text-xs text-amber-800 mt-1">{{ __('dues_assist.no_sms.'.($row['opt_out'] ? 'opt_out' : 'no_mobile')) }}</span>@endif
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif
        @endforeach
    @endif
</x-layouts.panel>
