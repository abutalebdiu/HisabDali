{{-- M80.18 /admin/safe_deals/gate: the lawyer's opinion without which there is no safe deal. Needs what SafeDealGateController::gate gives. Added by hand (batch 48). --}}
@php use App\Modules\SafeDeals\Models\SafeDealOpinion; use App\Support\Display; $w = fn (string $k, array $v = []) => __('safe_deals_admin.gate.'.$k, $v); $f = fn (string $k) => __('safe_deals_admin.gate.fields.'.$k); $blue = 'btn-primary !bg-indigo-600 hover:!bg-indigo-700'; @endphp
<x-layouts.admin :title="$w('title')">
    @include('safe_deals::admin.nav', ['here' => 'gate'])
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-2 max-w-3xl text-sm text-gray-600">{{ $w('intro') }}</p>
    <div class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">@include('safe_deals::partials.sources')<p class="mt-1">{{ $w('ask') }}</p></div>
    <section class="card max-w-3xl text-sm">
        <h2 class="mb-2 text-base font-semibold">{{ $w('now') }} @include('safe_deals::partials.on', ['on' => $gate !== null])</h2>
        @error('gate')<p class="error" role="alert">{{ $message }}</p>@enderror
        @if ($gate)@include('safe_deals::admin._gate', ['row' => $gate])@unless ($open)<p class="mt-2 text-amber-900">{{ $w('not_on') }} <a href="{{ route('admin.safe_deals.settings') }}" class="underline">{{ __('safe_deals_admin.settings.title') }}</a></p>@endunless @else<p class="text-gray-700">{{ $w('none') }}</p>@endif
        <p class="mt-2 text-gray-700">{{ $w('running', ['n' => Display::number($running)]) }}</p>
        @if ($may)
            <details class="mt-3 border-t border-gray-100 pt-3" @if ($errors->hasAny(['lawyer', 'opinion_on', 'words', 'answer_from', 'answer_ref', 'gate'])) open @endif><summary class="cursor-pointer font-medium text-indigo-700">{{ $w($gate ? 'form_new' : 'form') }}</summary>
                <form method="POST" action="{{ route('admin.safe_deals.open') }}" class="mt-3 space-y-3" novalidate>@csrf
                    <x-form.text name="lawyer" :label="$f('lawyer')" maxlength="150" required />
                    <x-form.date name="opinion_on" :label="$f('opinion_on')" :max="$today" required />
                    <x-form.textarea name="words" :label="$f('words')" maxlength="2000" rows="4" required />
                    <x-form.select name="answer_from" :label="$f('answer_from')" :options="collect(SafeDealOpinion::FROM)->mapWithKeys(fn ($k) => [$k => $w('from.'.$k)])->all()" required />
                    <x-form.text name="answer_ref" :label="$f('answer_ref')" :help="$w('help.answer_ref')" maxlength="150" required />
                    <button type="submit" class="{{ $blue }}">{{ $w('button') }}</button></form></details>
            @if ($gate)
                <details class="mt-3 border-t border-gray-100 pt-3" @error('reason') open @enderror><summary class="cursor-pointer text-red-700">{{ $w('shut.title') }}</summary>
                    <form method="POST" action="{{ route('admin.safe_deals.shut', $gate) }}" class="mt-3 space-y-3" novalidate>@csrf
                        <p class="text-gray-700">{{ $w('shut.help') }}</p><x-form.text name="reason" :label="$f('reason')" maxlength="500" required />
                        <button type="submit" class="btn-danger">{{ $w('shut.button') }}</button></form></details>
            @endif
        @endif
        @if ($past->isNotEmpty())<details class="mt-3 border-t border-gray-100 pt-3"><summary class="cursor-pointer">{{ $w('history') }}</summary><ul class="mt-2 divide-y divide-gray-100">@foreach ($past as $row)<li class="py-2">@include('safe_deals::admin._gate')</li>@endforeach</ul></details>@endif
    </section>
</x-layouts.admin>
