{{-- M73.03 SMS to guardians (/panel/school_messages, /panel/coaching_messages). Needs what EduMessageController::index() gives. Added by hand (batch 43). --}}
@php
    use App\Modules\EduMessages\Support\GuardianSms; use App\Modules\EduStudents\Support\Houses; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $w = fn (string $k, array $v = []) => Houses::say($house, 'edu_messages.'.$k, $v);
    $on = $settings['dues'];
    $can = $on && in_array(null, $blocks, true);
    $ticks = old('pick');
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mt-1 max-w-2xl text-sm text-gray-600">{{ $w($house === 'coaching' ? 'intro_coaching' : 'intro') }}</p>
    <p class="mb-3 mt-1 text-sm">{{ $w('balance', ['n' => Display::number($balance)]) }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ $w('buy') }}</a>@endif</p>
    @foreach (['pick', 'pick.*'] as $f)@error($f)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @if (($on || $settings['receipt']) && ! $open)<p class="mb-3 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('closed', GuardianSms::hourWords()) }}</p>@endif

    @if ($groups !== [] && $house !== 'tutor')
        <form method="GET" action="{{ Houses::route($house, 'messages.index') }}" class="mb-4 flex max-w-2xl flex-wrap items-end gap-2">
            <div class="min-w-0 flex-1"><label for="f_group" class="label">{{ $w('group.label') }}</label><select id="f_group" name="group" class="input"><option value="">{{ $w('group.all') }}</option>@foreach ($groups as $id => $label)<option value="{{ $id }}" @selected($group === $id)>{{ $label }}</option>@endforeach</select></div>
            <button type="submit" class="btn-secondary">{{ $w('group.show') }}</button>
        </form>
    @endif

    <h2 class="mb-2 font-semibold">{{ $w('nav.dues') }}</h2>
    @if (! $sees)<p class="card max-w-2xl text-sm text-gray-600">{{ $w('dues.hidden') }}</p>
    @elseif ($rows->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $w('dues.none') }}</p>
    @else
        @unless ($on)<p class="mb-2 max-w-2xl text-sm text-gray-600">{{ $w('dues.off') }}</p>@endunless
        <form method="POST" action="{{ Houses::route($house, 'messages.send') }}" class="max-w-2xl" novalidate>@csrf
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($rows as $id => $r)
                <li><label class="flex items-start gap-3 px-4 py-3">@if ($on)<input type="checkbox" name="pick[]" value="{{ $id }}" class="mt-0.5 h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" @checked($blocks[$id] === null && ($ticks === null || in_array($id, (array) $ticks, true))) @disabled($blocks[$id] !== null)>@endif<span class="min-w-0 flex-1"><span class="block font-medium">{{ $r->party->name }}</span><span class="block text-gray-600">{{ $r->list->map(fn ($s) => $s->label().', '.$s->plain())->implode('; ') }}</span><span class="block text-gray-600">{{ $w('dues.since', ['date' => Display::date(Carbon::parse($r->since))]) }}</span>@if ($r->without > 0)<span class="block text-xs text-amber-800">{{ $w('dues.some_without', ['n' => Display::number($r->without)]) }}</span>@endif @if ($on && $blocks[$id])<span class="block text-xs text-gray-600">{{ $w('dues.blocks.'.$blocks[$id]) }}</span>@endif</span><strong class="shrink-0 tabular-nums">{{ Money::show($r->owed) }}</strong></label></li>
            @endforeach</ul>
            @if ($count > $rows->count())<p class="mt-2 text-sm text-gray-600">{{ $w('dues.more', ['n' => Display::number($count), 'shown' => Display::number($rows->count())]) }}</p>@endif
            @if ($can)<button type="submit" class="btn-primary mt-3 w-full sm:w-auto">{{ $w('dues.look') }}</button>@elseif ($on)<p class="mt-3 text-sm text-amber-800">{{ $w('dues.nobody') }}</p>@endif
        </form>
    @endif

    @if ($without !== null)
        <details class="card mt-5 max-w-2xl"><summary class="cursor-pointer font-semibold">{{ $w('without.title') }}: {{ $w('without.count', ['n' => Display::number($without['count'])]) }}</summary>
            @if ($without['count'] === 0)<p class="mt-2 text-sm text-gray-600">{{ $w('without.none') }}</p>
            @else
                <p class="mt-2 text-sm text-gray-600">{{ $w('without.help') }}</p>
                <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($without['list'] as $r)
                    <li class="flex justify-between gap-3 py-2"><a href="{{ Houses::route($house, 'students.show', $r->student) }}" class="min-w-0 underline">{{ $r->student->label() }}, {{ $r->student->plain() }}</a><span class="shrink-0 text-gray-600">{{ $w('without.why.'.$r->why) }}</span></li>
                @endforeach</ul>
                @if ($without['count'] > $without['list']->count())<p class="mt-2 text-xs text-gray-500">{{ $w('without.more', ['shown' => Display::number($without['list']->count())]) }}</p>@endif
            @endif
        </details>
    @endif

    <form id="settings" method="POST" action="{{ Houses::route($house, 'messages.settings') }}" class="card mt-5 max-w-2xl space-y-3" novalidate>@csrf
        <h2 class="font-semibold">{{ $w('settings.title') }}</h2>
        <p class="text-sm text-gray-600">{{ $w('settings.cost') }}</p>
        <x-form.checkbox name="dues" :label="$w('settings.dues')" :checked="$on" :help="$w('settings.dues_help')" />
        @if ($house === 'tutor')@include('edu_tutor::partials.fee_day')@else
        <x-form.checkbox name="monthly" :label="$w('settings.monthly')" :checked="$settings['monthly']" :help="$w('settings.monthly_help')" />
        <x-form.number name="day" :label="$w('settings.day')" :value="$settings['day']" :decimals="0" />
        @endif
        <x-form.checkbox name="receipt" :label="$w('settings.receipt')" :checked="$settings['receipt']" :help="$w('settings.receipt_help')" />
        @includeWhen($house === 'coaching', 'edu_days::partials.sms_switches', ['settings' => $settings])
        <x-form.text name="words" :label="$w('settings.words')" :value="$settings['words']" :help="$w('settings.words_help')" maxlength="100" />
        <div class="text-sm"><p class="text-gray-600">{{ $w('settings.example', ['n' => Display::number($example['segments'])]) }}:</p><p class="mt-1 rounded-lg bg-gray-50 px-3 py-2">{{ $example['text'] }}</p></div>
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('ui.save') }}</button>
    </form>

    <section class="card mt-5 max-w-2xl text-sm"><h2 class="font-semibold">{{ $w('went.title') }}</h2>
        @if ($went->isEmpty())<p class="mt-1 text-gray-600">{{ $w('went.none') }}</p>
        @else<ul class="mt-1 divide-y divide-gray-100">@foreach ($went as $r)<li class="py-2">{{ $w('went.line', ['date' => Display::date(Carbon::parse($r->day)), 'kind' => $w('went.'.$r->kind), 'n' => Display::number($r->n)]) }}</li>@endforeach</ul>@endif
        @if (Access::allows('core.notification.sms.view'))<p class="mt-2"><a href="{{ route('panel.sms.index') }}" class="underline">{{ $w('went.all') }}</a></p>@endif
    </section>
</x-layouts.panel>
