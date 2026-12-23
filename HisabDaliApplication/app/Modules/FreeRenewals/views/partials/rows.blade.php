{{-- M47.05 Renewals as a list. Needs $rows (with party, project), $client true names the client. Added by hand (batch 29). --}}
@php use App\Support\Display; @endphp
<ul class="divide-y divide-gray-100">
    @foreach ($rows as $r)<li><a href="{{ route('panel.free_renewals.show', $r) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="block break-all font-medium">{{ $r->name }}</span><span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([$r->kindLabel(), $client ? $r->party?->name : null, $r->provider, $r->payer === 'client' ? __('free_renewals.payers.client') : null, $r->auto_renew ? __('free_renewals.by_itself') : null])) }}</span></span><span class="shrink-0 text-right text-sm"><span class="block tabular-nums">{{ Display::date($r->ends_on) }}</span>@include('free_renewals::partials.left', ['r' => $r])</span></a></li>@endforeach
</ul>
