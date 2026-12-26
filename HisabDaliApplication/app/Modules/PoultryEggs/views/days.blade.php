{{-- M57.04 Eggs by day and flock (/panel/poultry_eggs/days). Needs $rows (EggDays::rows), $sum, $period, $of, $query, $flocks, $formats. Added by hand (batch 35). --}}
@php use App\Modules\PoultryEggs\Support\EggWords; use App\Support\Display; use Carbon\CarbonImmutable; $keep = $of === null ? [] : ['flock' => $of]; $url = route('panel.poultry_eggs.days'); @endphp
<x-layouts.panel :title="__('poultry_eggs.days_title')">
    <a href="{{ route('panel.poultry_eggs.index') }}" class="btn-link !px-0">← {{ __('poultry_eggs.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('poultry_eggs.days_title') }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('poultry_eggs.share_help') }}</p>
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    @include('poultry_eggs::partials.period', ['url' => $url, 'keep' => $keep])
    @if (count($flocks) > 1)<nav class="mb-3 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('poultry_eggs.fields.flock') }}">@foreach ([null => __('poultry_eggs.all_flocks')] + $flocks as $id => $name)<a href="{{ route('panel.poultry_eggs.days', $period->query() + ($id === '' ? [] : ['flock' => $id])) }}" @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => (string) $of === (string) $id, 'border-gray-200 bg-white text-gray-600' => (string) $of !== (string) $id])>{{ $name }}</a>@endforeach</nav>@endif
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('poultry_eggs.no_days') }}</p>
    @else
        <p class="card mb-3 max-w-3xl !p-3"><strong>{{ EggWords::both($sum['good']) }}</strong>@if ($sum['broken'] > 0) · {{ __('poultry_eggs.broken_n', ['n' => Display::number($sum['broken'])]) }}@endif</p>
        <div class="card max-w-3xl overflow-x-auto p-0 text-sm">
            <table class="w-full">
                <thead><tr class="border-b border-gray-200 text-left text-xs text-gray-500">@foreach (['day', 'name', 'good', 'broken', 'birds', 'share'] as $c)<th @class(['px-3 py-2 font-medium', 'text-right' => ! in_array($c, ['day', 'name'], true)])>{{ __('poultry_eggs.columns.'.$c) }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-gray-100">@foreach ($rows as $r)<tr><td class="whitespace-nowrap px-3 py-2"><a href="{{ route('panel.poultry_eggs.index', ['day' => $r->day]) }}" class="hover:underline">{{ Display::date(CarbonImmutable::parse($r->day)) }}</a></td><td class="px-3 py-2">{{ $r->name }}</td><td class="px-3 py-2 text-right">{{ EggWords::both($r->good) }}</td><td class="px-3 py-2 text-right">{{ $r->broken ? Display::number($r->broken) : '' }}</td><td class="px-3 py-2 text-right">{{ Display::number($r->birds) }}</td><td class="px-3 py-2 text-right">{{ $r->share }}</td></tr>@endforeach</tbody>
            </table>
        </div>
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.poultry_eggs.days', $query + ['export' => $f])])
    @endif
</x-layouts.panel>
