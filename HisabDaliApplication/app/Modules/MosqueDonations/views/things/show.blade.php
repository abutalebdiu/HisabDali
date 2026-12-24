{{-- M48.02 One gift in kind. Needs $t, $papers. Added by hand (batch 30). --}}
@php use App\Support\Access\Access; use App\Support\Display; $f = fn (string $k) => __('mosque_donations.fields.'.$k); $w = fn (string $k, array $v = []) => __('mosque_donations.things.'.$k, $v); @endphp
<x-layouts.panel :title="$t->what">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mosque_donations.things.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $t->what }}</h1>
    @if ($t->cancelled_at)<p class="card my-3 max-w-2xl text-red-700" role="alert">{{ $w('cancelled', ['reason' => $t->cancel_reason]) }}</p>@endif
    <section class="card my-3 max-w-2xl"><dl class="grid gap-3 text-sm sm:grid-cols-2">
        <div><dt class="text-gray-600">{{ $f('who') }}</dt><dd class="font-medium">{{ $t->party?->name ?? __('mosque_donations.a_donor') }}</dd></div>
        <div><dt class="text-gray-600">{{ $f('got_on') }}</dt><dd class="font-medium">{{ Display::date($t->got_on) }} · {{ Display::digits($t->label()) }}</dd></div>
        @foreach (['how_much', 'worth_words', 'note'] as $k)@if ($t->$k)<div><dt class="text-gray-600">{{ $f($k) }}</dt><dd>{{ $t->$k }}</dd></div>@endif @endforeach
        <div><dt class="text-gray-600">{{ $w('by') }}</dt><dd>{{ $t->creator?->name }}</dd></div></dl>
        @if ($t->hide_name)<p class="mt-3 text-sm text-gray-600">{{ __('mosque_donations.one.hidden') }}</p>@endif
        <div class="mt-4 flex flex-wrap gap-2">@foreach ($papers as $i => $paper)<a href="{{ route('panel.mosque_donations.things.receipt', [$t, 'paper' => $paper]) }}" target="_blank" rel="noopener" @class(['btn-primary' => $i === 0, 'btn-secondary' => $i > 0])>{{ __('mosque_donations.actions.print') }}: {{ __('mosque_donations.papers.'.$paper) }}</a>@endforeach</div>
        <p class="help mt-3">{{ $w('keep') }}</p></section>
    @if ($t->cancelled_at === null && Access::allows('community.mosque.donation.manage'))
        <details class="card max-w-2xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ $w('cancel') }}</summary><form method="POST" action="{{ route('panel.mosque_donations.things.cancel', $t) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-sm text-gray-700">{{ $w('cancel_help') }}</p><x-form.text name="reason" :label="$f('reason')" maxlength="200" required /><button type="submit" class="btn-danger">{{ $w('cancel') }}</button></form></details>
    @endif
</x-layouts.panel>
