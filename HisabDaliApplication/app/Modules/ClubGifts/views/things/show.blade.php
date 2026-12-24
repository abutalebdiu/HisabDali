{{-- M51.02 One gift in kind. Needs $t, $papers. Added by hand (batch 31). --}}
@php use App\Support\Access\Access; use App\Support\Display; $f = fn (string $k) => __('club_gifts.fields.'.$k); $w = fn (string $k, array $v = []) => __('club_gifts.things.'.$k, $v); @endphp
<x-layouts.panel :title="$t->what">
    <p class="mb-2 text-sm"><a href="{{ route('panel.club_gifts.things.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $t->what }}</h1>
    @if ($t->cancelled_at)<p class="card my-3 max-w-2xl text-red-700" role="alert">{{ $w('cancelled', ['reason' => $t->cancel_reason]) }}</p>@endif
    <section class="card my-3 max-w-2xl"><dl class="grid gap-3 text-sm sm:grid-cols-2">
        <div><dt class="text-gray-600">{{ $f('who') }}</dt><dd class="font-medium">{{ $t->party?->name ?? __('club_gifts.a_donor') }}</dd></div>
        <div><dt class="text-gray-600">{{ $f('got_on') }}</dt><dd class="font-medium">{{ Display::date($t->got_on) }} · {{ Display::digits($t->label()) }}</dd></div>
        @foreach (['how_much', 'worth_words', 'note'] as $k)@if ($t->$k)<div><dt class="text-gray-600">{{ $f($k) }}</dt><dd>{{ $t->$k }}</dd></div>@endif @endforeach
        @if ($t->work)<div><dt class="text-gray-600">{{ $f('operation_id') }}</dt><dd>{{ $t->work->name }}</dd></div>@endif
        @if ($t->foreign_country)<div><dt class="text-gray-600">{{ __('club_people.fields.donor_from') }}</dt><dd>@if ($t->foreign_from){{ __('club_people.abroad.'.$t->foreign_from) }}, @endif{{ $t->foreign_country }}</dd></div><div><dt class="text-gray-600">{{ __('club_foreign.fields.approval_no') }}</dt><dd>{{ $t->approval_no }}, {{ Display::date($t->approval_on) }}</dd></div>@endif
        <div><dt class="text-gray-600">{{ $w('by') }}</dt><dd>{{ $t->creator?->name }}</dd></div></dl>
        @if ($t->hide_name)<p class="mt-3 text-sm text-gray-600">{{ __('club_gifts.one.hidden') }}</p>@endif
        <div class="mt-4 flex flex-wrap gap-2">@foreach ($papers as $i => $paper)<a href="{{ route('panel.club_gifts.things.receipt', [$t, 'paper' => $paper]) }}" target="_blank" rel="noopener" @class(['btn-primary' => $i === 0, 'btn-secondary' => $i > 0])>{{ __('club_gifts.actions.print') }}: {{ __('club_gifts.papers.'.$paper) }}</a>@endforeach</div>
        <p class="help mt-3">{{ $w('keep') }}</p></section>
    @if ($t->cancelled_at === null && Access::allows('community.club.gift.manage'))
        <details class="card max-w-2xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ $w('cancel') }}</summary><form method="POST" action="{{ route('panel.club_gifts.things.cancel', $t) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-sm text-gray-700">{{ $w('cancel_help') }}</p><x-form.text name="reason" :label="$f('reason')" maxlength="200" required /><button type="submit" class="btn-danger">{{ $w('cancel') }}</button></form></details>
    @endif
</x-layouts.panel>
