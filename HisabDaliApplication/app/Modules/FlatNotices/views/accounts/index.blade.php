{{-- M50.05 The monthly accounts for every member (/panel/flat_notices/accounts). Needs $months, $published, $stale. Added by hand (batch 31). --}}
@php use App\Modules\MosquePublic\Support\Months; use App\Support\Display; $w = fn (string $k, array $v = []) => __('flat_notices.account.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @include('flat_notices::partials.nav', ['at' => 'accounts'])
    @if ($months->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $w('none') }}</p>
    @else<ul class="card max-w-2xl divide-y divide-gray-100 !p-0">@foreach ($months as $ym) @php $row = $published->get($ym); @endphp
        <li><a href="{{ $row === null ? route('panel.flat_notices.accounts.month', $ym) : route('panel.flat_notices.accounts.show', $row) }}" class="flex items-center justify-between gap-3 px-4 py-3"><span class="font-medium text-emerald-800">{{ Months::label($ym) }}</span>
            <span @class(['text-sm', 'text-gray-600' => $row === null, 'text-emerald-800' => $row !== null])>{{ $row === null ? $w('not_yet') : $w('published_on', ['date' => Display::date($row->published_at->timezone('Asia/Dhaka'))]) }}@if ($row !== null && in_array((string) $row->getKey(), $stale, true))<span class="block text-amber-800">{{ $w('stale') }}</span>@endif</span></a></li>
    @endforeach</ul>@endif
</x-layouts.panel>
