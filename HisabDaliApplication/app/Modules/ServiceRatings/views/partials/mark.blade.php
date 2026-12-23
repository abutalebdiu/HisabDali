{{-- M81.12 One mark in a list: what, which job, when, how it stands, the words of both. Needs $mark (with booking), $link (address of the booking or null). Added by hand (batch 24). --}}
@php use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Support\Display; $key = $mark->stateKey(); @endphp
<p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
    <span @class(['font-medium text-gray-900', 'line-through text-gray-400' => $key === 'taken'])>{{ $mark->kindLabel() }}</span>
    @if ($mark->weight > 1 && $mark->counts())<span class="text-xs text-gray-600">({{ __('service_rating.marks.weight', ['count' => Display::number($mark->weight)]) }})</span>@endif
    <span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-amber-100 text-amber-900' => in_array($key, ['counted', 'kept', 'asked'], true), 'bg-gray-100 text-gray-700' => in_array($key, ['excused', 'taken'], true)])>{{ __('service_rating.marks.states.'.$key) }}</span>
</p>
<p class="mt-0.5 text-sm text-gray-600">{{ $mark->booking?->words() }} · @if ($link)<a href="{{ $link }}" class="btn-link !px-0 font-mono">{{ $mark->booking?->number }}</a>@else<span class="font-mono">{{ $mark->booking?->number }}</span>@endif · {{ W::time($mark->created_at) }}</p>
@if ($mark->objection)<p class="mt-1 whitespace-pre-line break-words text-sm text-gray-700"><span class="text-gray-500">{{ __('service_rating.marks.objection') }}:</span> {{ W::covered($mark->objection) }}</p>@endif
@if ($mark->decision_note)<p class="mt-1 whitespace-pre-line break-words text-sm text-gray-700"><span class="text-gray-500">HisabDali:</span> {{ $mark->decision_note }}</p>@endif
