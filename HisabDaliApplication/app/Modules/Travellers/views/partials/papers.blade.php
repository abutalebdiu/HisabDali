{{-- M44.02 What a journey still needs of somebody's papers; also for the page of a booking (T2). Needs $papers (Travellers::papersFor()). Added by hand (batch 27). --}}
<ul class="mt-1 space-y-1 text-sm">
    @foreach ($papers as $paper)
        <li class="flex items-start gap-2"><span @class(['mt-0.5 shrink-0 rounded-full px-2 py-0.5 text-xs', 'bg-emerald-50 text-emerald-800' => $paper['state'] === 'ok', 'bg-amber-50 text-amber-900' => $paper['state'] !== 'ok'])>{{ __('travellers.states.'.$paper['state']) }}</span><span>{{ $paper['text'] }}</span></li>
    @endforeach
</ul>
