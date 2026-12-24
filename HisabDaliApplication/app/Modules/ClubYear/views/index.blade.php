{{-- M51.05 The annual reports: one line for each year of the books (/panel/club_year). Needs $years, $reports (by first day), $stale, $may. By hand (batch 32): the list is that of the years, not of rows. --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('club_years.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-4 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    <ul class="max-w-3xl space-y-3">@foreach ($years as $y)
        @php $r = $reports->get($y['starts_on']); $final = $r?->isFinal(); @endphp
        <li class="card"><div class="flex flex-wrap items-start justify-between gap-3">
            <div><a href="{{ route('panel.club_year.show', $y['starts_on']) }}" class="text-lg font-semibold text-emerald-800 hover:underline">{{ Display::digits($y['name']) }}</a>
                <p class="text-sm text-gray-600">{{ $w('days', ['from' => Display::date(\Illuminate\Support\Carbon::parse($y['starts_on'])), 'until' => Display::date(\Illuminate\Support\Carbon::parse($y['ends_on']))]) }}@if ($y['state'] === 'running') · {{ $w('running') }}@endif</p>
                <p class="mt-1 text-sm">@if ($final)<span class="text-emerald-800">{{ $w('final_on', ['date' => Display::date($r->final_at->timezone('Asia/Dhaka'))]) }}</span>@else<span class="text-gray-700">{{ $w($r ? 'has_draft' : 'no_words') }}</span>@endif</p>
                @if (in_array($y['starts_on'], $stale, true))<p class="mt-1 text-sm text-amber-800">{{ $w('stale') }}</p>@endif</div>
            <div class="flex flex-wrap gap-2"><a href="{{ route('panel.club_year.show', $y['starts_on']) }}" class="btn-secondary">{{ $w('look') }}</a>
                @if ($may)<a href="{{ route('panel.club_year.audit', $y['starts_on']) }}" class="btn-secondary">{{ $w('for_audit') }}</a>@endif</div>
        </div></li>
    @endforeach</ul>
</x-layouts.panel>
