{{-- M52.01 Entries by day. Needs $days (EntryList::byDay). Added by hand (batch 32). --}}
@php
    use App\Modules\HomeMoney\Support\EntryList;
    use App\Modules\Ledger\Support\Money;
    $colour = ['in' => 'text-emerald-700', 'out' => 'text-gray-900', 'moved' => 'text-gray-500'];
    $sign = ['in' => '+', 'out' => '−', 'moved' => ''];
@endphp
@foreach ($days as $day => $rows)
    <section class="mb-3">
        <h3 class="mb-1 text-sm font-medium text-gray-500">{{ EntryList::dayLabel($day) }}</h3>
        <ul class="divide-y divide-gray-100 rounded-xl border border-gray-200 bg-white">
            @foreach ($rows as $r)
                <li>
                    <a @if ($r['url']) href="{{ $r['url'] }}" @endif class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                        <span class="min-w-0">
                            <span class="block break-words font-medium">{{ $r['title'] }}</span>
                            <span class="block break-words text-xs text-gray-500">{{ $r['place'] }}@if ($r['words']){{ $r['place'] !== '' ? ' · ' : '' }}{{ \Illuminate\Support\Str::limit($r['words'], 80) }}@endif</span>
                        </span>
                        <span class="shrink-0 font-semibold {{ $colour[$r['side']] }}">{{ $sign[$r['side']] }}{{ Money::show($r['paisa']) }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endforeach
