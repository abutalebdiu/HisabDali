{{-- M48.01 One committee: who holds which post, who left, what comes next. Needs $committee, $sitting, $left, $today, $mobiles, $may, $usual, $years. Added by hand (batch 29). --}}
@php use App\Modules\CommunityPeople\Support\PeopleList; use App\Support\Access\Access; use App\Support\Display; $c = $committee; $w = fn (string $k, array $v = []) => __('committees.'.$k, $v); $open = $c->isOpen(); @endphp
<x-layouts.panel :title="$c->name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.committees.index') }}" class="btn-link !px-0">← {{ $w('back') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $c->name }}</h1><p class="text-gray-700">{{ $c->kindLabel() }} · @include('committees::partials.days', ['committee' => $c])</p>
            @if (! $open && $c->end_words)<p class="text-sm text-gray-600">{{ $c->end_words }}</p>@endif
            @if ($c->approved_by)<p class="text-sm text-gray-600">{{ $w('paper.approved', ['who' => $c->approved_by]) }}</p>@endif
            @if (($c->daysLeft($today) ?? 0) < 0)<p class="mt-1 text-sm font-medium text-amber-800">{{ $w('days.over', ['date' => Display::date($c->until_on)]) }}</p>@endif</div>
        <div class="flex flex-wrap gap-2">
            @if ($may)<a href="{{ route('panel.committees.people.create', $c) }}" class="btn-primary">+ {{ $w('add') }}</a><a href="{{ route('panel.committees.edit', $c) }}" class="btn-secondary">{{ __('ui.edit') }}</a>@if ($sitting->isNotEmpty())<a href="{{ route('panel.committees.create', ['copy' => $c->getKey()]) }}" class="btn-secondary">{{ $w('copy.button') }}</a>@endif @endif
        </div>
    </div>
    <section class="card mb-4 max-w-3xl !p-0"><h2 class="px-4 pt-4 font-semibold">{{ $w($open ? 'sitting' : 'sat') }} ({{ Display::number($sitting->count()) }})</h2>
        @if ($sitting->isEmpty())<p class="px-4 pb-4 pt-1 text-sm text-gray-600">{{ $w('nobody') }}</p>
        @else<ul class="mt-2 divide-y divide-gray-100">@foreach ($sitting as $seat)
            <li class="flex items-start justify-between gap-3 px-4 py-3"><span class="min-w-0"><span class="block text-sm text-gray-600">{{ $seat->postLabel() }}</span><span class="block text-base font-medium">{{ $seat->name() }}</span>
                <span class="block text-sm text-gray-600">@if ($mobiles && $seat->party?->mobile)<a href="tel:{{ $seat->party->mobile }}" class="underline">{{ PeopleList::mobile($seat->party->mobile) }}</a>@endif @if (! $seat->from_on->equalTo($c->from_on)) {{ $w('days.from', ['from' => Display::date($seat->from_on)]) }}@endif</span></span>
                @if ($may)<a href="{{ route('panel.committees.people.edit', [$c, $seat]) }}" class="btn-link shrink-0 !px-0">{{ $w('change') }}</a>@endif</li>
        @endforeach</ul>@endif
    </section>
    @if ($left->isNotEmpty())
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ $w('left') }}</h2><ul class="mt-2 space-y-2 text-sm">@foreach ($left as $seat)<li class="flex justify-between gap-3"><span><span class="font-medium">{{ $seat->name() }}</span>, {{ $seat->postLabel() }}: {{ $w('days.both', ['from' => Display::date($seat->from_on), 'until' => Display::date($seat->until_on)]) }}@if ($seat->left_reason) ({{ $seat->left_reason }})@endif</span>@if ($may)<a href="{{ route('panel.committees.people.edit', [$c, $seat]) }}" class="btn-link shrink-0 !px-0">{{ $w('change') }}</a>@endif</li>@endforeach</ul></section>
    @endif
    @if ($c->notes)<section class="card mb-4 max-w-3xl"><p class="whitespace-pre-line text-sm">{{ $c->notes }}</p></section>@endif
    @if ($sitting->isNotEmpty())<p class="mb-4 flex flex-wrap gap-x-4 text-sm"><a href="{{ route('panel.committees.print', $c) }}" class="underline">{{ $w('print') }}</a>@if ($mobiles)<a href="{{ route('panel.committees.print', ['committee' => $c, 'mobiles' => 1]) }}" class="underline">{{ $w('print_mobiles') }}</a>@endif</p>@endif
    <p class="help max-w-3xl">{{ $w('rights') }} @if (Access::allows('core.business.member.view'))<a href="{{ route('panel.staff.index') }}" class="underline">{{ $w('rights_link') }}</a>@endif</p>
    @if ($usual !== null && $open)<p class="help max-w-3xl">{{ $w('hint', ['n' => Display::number($usual)]) }}</p>@endif
    @if ($years !== null && $open)<p class="help max-w-3xl">{{ $w('years', ['n' => Display::number($years)]) }}</p>@endif
    @if ($may)
        <div class="mt-4 max-w-3xl space-y-3">
            @if ($open)
                <details class="card" @if ($errors->hasAny(['day', 'words'])) open @endif><summary class="cursor-pointer font-semibold">{{ $w('end.title') }}</summary><p class="help">{{ $w('end.help') }}</p>
                    <form method="POST" action="{{ route('panel.committees.end', $c) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.date name="day" :label="$w('fields.day')" :value="$today" required /><x-form.text name="words" :label="$w('fields.words')" maxlength="200" /><button type="submit" class="btn-danger">{{ $w('end.button') }}</button></form></details>
            @else<form method="POST" action="{{ route('panel.committees.reopen', $c) }}">@csrf<button type="submit" class="btn-secondary">{{ $w('reopen') }}</button></form>@endif
            @if ($sitting->isEmpty() && $left->isEmpty())<form method="POST" action="{{ route('panel.committees.destroy', $c) }}">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 !text-red-700">{{ $w('delete.button') }}</button><p class="help">{{ $w('delete.help') }}</p></form>@endif
        </div>
    @endif
</x-layouts.panel>
