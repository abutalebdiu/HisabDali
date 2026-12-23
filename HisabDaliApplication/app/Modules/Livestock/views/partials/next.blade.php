{{-- M30.02 The next dates of vaccines, worming and births. Needs $next (records), $of (key). Added by hand (batch 25). --}}
@php use App\Modules\Livestock\Support\LivestockSettings; use App\Support\Display; $now = LivestockSettings::today(); @endphp
@if ($next->isNotEmpty())
    <section class="card mb-4" aria-labelledby="next-dates">
        <h2 id="next-dates" class="font-semibold">{{ __('livestock.next_dates') }}</h2>
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($next as $n)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span class="min-w-0"><a href="{{ route('panel.livestock.records.show', $n) }}" class="font-medium hover:underline">{{ Display::date($n->next_on) }}</a> · {{ __('livestock.care.'.$n->kind, ['name' => $n->detail('name', '')]) }}@if ($n->next_on->toDateString() < $now) <span class="text-xs text-amber-800">({{ __('livestock.late') }})</span>@endif</span>
                    @allowed('agri.livestock.record.create')<a href="{{ route('panel.livestock.records.create', ['of' => $of, 'kind' => $n->kind === 'breeding' ? 'birth' : $n->kind, 'answers' => $n->getKey()]) }}" class="btn-secondary !py-1">{{ __($n->kind === 'breeding' ? 'livestock.born_now' : 'livestock.given_now') }}</a>@endallowed
                </li>
            @endforeach
        </ul>
    </section>
@endif
