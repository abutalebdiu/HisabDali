{{-- M52.06 Headings with a bar, beside what they were before and beside the budget. Needs $rows, $was (lang key), $none; $link = fn (heading id) => address of its entries, or null. Added by hand (batch 32). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
@if ($rows === [])
    <p class="text-sm text-gray-600">{{ $none }}</p>
@else
    <ul class="space-y-3">
        @foreach ($rows as $h)
            <li>
                <div class="flex items-baseline justify-between gap-3"><span class="min-w-0 break-words">@if ($link ?? null)<a href="{{ $link($h['id']) }}" class="hover:underline">{{ $h['name'] }}</a>@else{{ $h['name'] }}@endif</span><span class="shrink-0 font-semibold tabular-nums">{{ Money::signed($h['paisa']) }}</span></div>
                <div class="mt-1 h-2 rounded-full bg-gray-100" role="img" aria-label="{{ __('home_reports.bar', ['name' => $h['name'], 'percent' => Display::number($h['bar'])]) }}"><div @class(['h-2 rounded-full', 'bg-amber-500' => ($h['percent'] ?? 0) > 100, 'bg-emerald-500' => ($h['percent'] ?? 0) <= 100]) style="width: {{ $h['bar'] }}%"></div></div>
                <p class="mt-0.5 text-xs text-gray-600">{{ __($was, ['amount' => Money::signed($h['before'])]) }}@if ($h['limit'] !== null) · {{ __('home_reports.budget_of', ['limit' => Money::show($h['limit']), 'percent' => Display::number($h['percent'])]) }}@endif</p>
            </li>
        @endforeach
    </ul>
@endif
