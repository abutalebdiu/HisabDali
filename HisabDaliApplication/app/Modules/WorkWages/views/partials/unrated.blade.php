{{-- M70.03, M71.03, M72.03 Work without a rate or a sum, with the way to set one. Needs $unrated (Reckon::plan), $base, $manage. Added by hand (batch 42). --}}
@php use App\Support\Display; @endphp
@if ($unrated !== [])
    <section class="card mb-4 max-w-3xl border-amber-300 bg-amber-50 text-sm"><h2 class="text-base font-semibold">{{ __('work_wages.unrated.title') }}</h2><p class="help">{{ __('work_wages.unrated.help') }}</p>
        <ul class="mt-1 divide-y divide-amber-200">@foreach ($unrated as $u) @php $e = $u['entry']; @endphp
            <li class="flex flex-wrap items-center justify-between gap-3 py-1.5"><span>{{ $e->label() }}@if ($e->kind !== 'job') ({{ __('work_wages.n_entries', ['n' => Display::number($u['n'])]) }})@else · {{ $e->party?->name }} · {{ Display::date($e->day) }}@endif</span>
                @if (! $manage)@elseif ($e->kind === 'job')@include('work_wages::partials.agree', ['entry' => $e])@else<a href="{{ route($base.'rates.create', array_filter($e->kind === 'day' ? ['basis' => 'day', 'party' => (string) $e->party_id] : ['item' => $e->item_id, 'step' => $e->step])) }}" class="btn-link shrink-0">{{ __('work_wages.unrated.set') }}</a>@endif</li>@endforeach</ul></section>
@endif
