{{-- M47.04 One person of the team: owed, agreed work, what was earned, payments (/panel/free_team/people/{person}). Needs what TeamController::show gives. Added by hand (batch 29). --}}
@php use App\Modules\FreeTeam\Support\Earnings; use App\Modules\Ledger\Support\Money; use App\Support\Display; $open = $manage && ! $person->isArchived(); @endphp
<x-layouts.panel :title="$person->name()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_team.index') }}" class="btn-link !px-0">← {{ __('free_team.title') }}</a></p>
    <div class="mb-3 flex max-w-3xl flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $person->name() }}</h1>
            <p class="text-gray-700">{{ implode(' · ', array_filter([$person->kindLabel(), $person->skill, $person->hour_paisa ? __('free_team.per_hour', ['sum' => Money::show($person->hour_paisa)]) : null, $person->percent_bp ? __('free_team.percent_n', ['n' => Display::quantity($person->percent_bp / 100)]) : null, $person->isArchived() ? __('free_team.people.gone') : null])) }}</p>
            @if ($mobile && $person->party?->mobile)<p class="text-sm"><a href="tel:{{ $person->party->mobile }}" class="btn-link !px-0">{{ Display::digits($person->party->mobile) }}</a></p>@endif
            @if ($person->membership)<p class="text-sm text-gray-600">{{ __('free_team.people.login', ['name' => $person->membership->name]) }}</p>@endif
            @if ($person->note)<p class="text-sm text-gray-600">{{ $person->note }}</p>@endif</div>
        <div class="flex flex-wrap gap-2">
            @if ($open)<a href="{{ route('panel.free_team.earn', $person) }}" class="btn-primary">{{ __('free_team.buttons.earn') }}</a>@endif
            @if ($balance['owed'] > 0)@allowed('service.freelance.team.pay')<a href="{{ route('panel.free_team.pay', ['person' => $person->getKey()]) }}" class="btn-secondary">{{ __('free_team.buttons.pay') }}</a>@endallowed @endif
        </div>
    </div>
    @error('form')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
    @error('reason')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($employee)<p class="mb-3 max-w-3xl rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">{{ __('free_team.employee') }}</p>@endif
    <dl class="mb-2 grid max-w-3xl grid-cols-3 gap-2 text-sm">
        @foreach (['earned', 'paid', 'owed'] as $k)<div class="card !p-3"><dt class="text-gray-600">{{ __('free_team.project.'.$k) }}</dt><dd class="font-semibold tabular-nums sm:text-lg">{{ Money::show($balance[$k]) }}</dd></div>@endforeach
    </dl>
    @if ($balance['books'] > $balance['owed'])<p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('free_team.books_more', ['sum' => Money::show($balance['books'] - $balance['owed'])]) }}</p>@elseif ($balance['earned'] - $balance['paid'] > $balance['owed'])<p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('free_team.books_less') }}</p>@endif

    @if ($open && $waiting !== [])<section class="card mb-4 mt-3 max-w-3xl"><h2 class="font-semibold">{{ __('free_team.waiting') }}</h2><ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($waiting as $id => $minutes)@isset($names[$id])<li class="flex items-center justify-between gap-3 py-2"><span>{{ $names[$id]->name }}<span class="block text-gray-600">{{ Earnings::time($minutes) }}</span></span><a href="{{ route('panel.free_team.earn', [$person, 'project' => $id]) }}" class="btn-secondary shrink-0">{{ __('free_team.buttons.write') }}</a></li>@endisset @endforeach</ul></section>@endif

    <section id="works" class="card mb-4 mt-3 max-w-3xl"><h2 class="font-semibold">{{ __('free_team.works.title') }}</h2>
        @if ($works->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('free_team.works.none') }}</p>@else
        <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($works as $w)<li class="py-2"><div class="flex justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ $w->what }}</span> · {{ $w->project?->shownName() }}<span class="block text-gray-600">{{ Display::date($w->agreed_on) }}@if ($w->due_on) · {{ __('free_team.works.due', ['date' => Display::date($w->due_on)]) }}@endif @unless ($w->isOpen()) · {{ __('free_team.work_states.'.$w->state) }}@if ($w->state_reason): {{ $w->state_reason }}@endif @endunless</span>@if ($w->note)<span class="block text-gray-600">{{ $w->note }}</span>@endif</span><span class="shrink-0 text-right">@include('free_team::partials.work_sum', ['w' => $w, 'sofar' => $done[(string) $w->getKey()]])</span></div>
            @if ($open)<div class="mt-1 flex flex-wrap items-center gap-3 text-xs">@if ($w->isOpen() && $w->project?->operation?->isShown() !== false)<a href="{{ route('panel.free_team.earn', [$person, 'project' => $w->project_id]) }}#w{{ $w->getKey() }}" class="btn-link !px-0">{{ __('free_team.buttons.write') }}</a>@endif
                @foreach ($w->isOpen() ? ['done', ...($done[(string) $w->getKey()] === 0 ? ['cancelled'] : [])] : ($w->state === 'done' ? ['open'] : []) as $to)<form method="POST" action="{{ route('panel.free_team.work.state', $w) }}">@csrf<input type="hidden" name="to" value="{{ $to }}"><button type="submit" class="btn-link !px-0">{{ __('free_team.works.to.'.$to) }}</button></form>@endforeach</div>@endif</li>@endforeach</ul>@endif
        @if ($open && $projects !== [])
            <details id="agree" class="mt-3 border-t border-gray-100 pt-3" @if ($errors->hasAny(['project_id', 'basis', 'what', 'total', 'due', 'day']) || $errors->has('percent') && old('basis')) open @endif><summary class="cursor-pointer font-medium text-emerald-800">+ {{ __('free_team.buttons.agree') }}</summary>
                <form method="POST" action="{{ route('panel.free_team.work.store', $person) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
                    <x-form.select name="project_id" :label="__('free_team.fields.project_id')" :options="$projects" required />
                    <x-form.text name="what" :label="__('free_team.fields.what')" maxlength="120" required />
                    <x-form.select name="basis" :label="__('free_team.fields.basis')" :options="\Illuminate\Support\Arr::only(__('free_team.bases'), ['piece', 'percent'])" value="piece" required />
                    <x-form.number name="total" :label="__('free_team.fields.total')" :help="__('free_team.works.total_help')" />
                    <x-form.number name="percent" id="work_percent" :label="__('free_team.fields.percent')" :value="$person->percent_bp ? Money::toTaka($person->percent_bp) : null" :help="__('free_team.works.percent_help')" />
                    <x-form.date name="day" :label="__('free_team.fields.agreed_on')" :value="$today" required />
                    <x-form.date name="due" :label="__('free_team.fields.due')" />
                    <x-form.text name="note" id="work_note" :label="__('free_team.fields.note')" maxlength="250" />
                    <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('free_team.buttons.keep') }}</button></div>
                </form></details>
        @endif
    </section>

    <section id="earned" class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('free_team.earned.title') }}</h2>
        @if ($earnings->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('free_team.earned.none') }}</p>@else<ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($earnings as $e)@include('free_team::partials.earning', ['e' => $e, 'undo' => $mayUndo])@endforeach</ul>@endif
    </section>

    <section id="payments" class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('free_team.payments.title') }}</h2>
        @if ($payments->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('free_team.payments.none') }}</p>@else<ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($payments as $p)<li class="flex justify-between gap-3 py-2"><span><a href="{{ route('panel.free_team.payment', $p->run_id) }}" class="font-medium hover:underline">{{ Display::date($p->run->paid_on) }}</a> · {{ $p->run->account?->label() }}<span class="block text-gray-600">{{ implode(' · ', array_filter([$p->run->reference, $p->run->note])) }}</span>@if ($p->stands())<a href="{{ route('panel.free_team.slip', $p) }}" class="btn-link !px-0 text-xs">{{ __('free_team.buttons.slip') }}</a>@else<span class="text-xs text-red-700">{{ __('free_team.undone') }}</span>@endif</span><span @class(['shrink-0 tabular-nums', 'text-gray-400 line-through' => ! $p->stands()])>{{ Money::show($p->amount_paisa) }}</span></li>@endforeach</ul>@endif
    </section>

    @if ($manage)
        <details id="change" class="card mb-4 max-w-3xl" @if ($errors->hasAny(['name', 'mobile', 'kind', 'membership_id', 'skill', 'hour']) || $errors->has('percent') && ! old('basis')) open @endif><summary class="cursor-pointer font-semibold">{{ __('free_team.people.change') }}</summary>
            <form method="POST" action="{{ route('panel.free_team.person.update', $person) }}" class="mt-3 space-y-3" novalidate>@csrf @method('PUT') @include('free_team::partials.person_form', ['p' => $person])<button type="submit" class="btn-primary">{{ __('free_team.buttons.keep') }}</button></form></details>
        <form method="POST" action="{{ route('panel.free_team.person.away', $person) }}">@csrf<input type="hidden" name="away" value="{{ $person->isArchived() ? 0 : 1 }}"><button type="submit" class="btn-link !px-0 text-sm">{{ __('free_team.buttons.'.($person->isArchived() ? 'restore' : 'archive')) }}</button></form>
    @endif
</x-layouts.panel>
