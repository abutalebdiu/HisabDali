{{--
    M48.06 One version as the page will look, and what can be done with it: approve, take back, throw away, print. Needs $account, $list,
    $over, $stale, $mayPrepare, $mayApprove, $own, $posts, $seal, $code, $open, $module. Added by hand (batch 30).
--}}
@php use App\Support\Display; use App\Support\TickBox; $month = $account->monthLabel(); $picked = TickBox::picked('posts', []); @endphp
<x-layouts.panel :title="$month">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mosque_public.month', $account->ym()) }}" class="btn-link !px-0">← {{ $month }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $month }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('mosque_public.version', ['n' => Display::number($account->version)]) }} · {{ $account->stateLabel() }}</p>
    @if ($stale)
        <div class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-900" role="alert"><p class="font-semibold">{{ __('mosque_public.stale') }}</p><p class="mt-1">{{ __($account->isDraft() ? 'mosque_public.stale_draft' : 'mosque_public.stale_text') }}</p>
            @if ($mayPrepare)<a href="{{ route('panel.mosque_public.month', $account->ym()) }}" class="btn-secondary mt-2">{{ __('mosque_public.make_again') }}</a>@endif</div>
    @endif
    @if ($account->isDraft() || $account->isPublished())@include('mosque_public::partials.qr')@endif
    <div class="grid gap-4 lg:grid-cols-2">
        <section>
            <h2 class="mb-2 font-semibold">{{ __('mosque_public.preview') }}</h2>
            @include('qr_codes::public._style') @include('mosque_public::partials.style')
            <div class="qrp"><div class="box mpa">@include('mosque_public::partials.body')</div></div>
        </section>
        <div class="space-y-4">
            @if ($account->isDraft() || $account->isPublished())<a href="{{ route('panel.mosque_public.print', $account) }}" target="_blank" rel="noopener" class="btn-secondary w-full justify-center py-3">{{ __($account->isDraft() ? 'mosque_public.print.draft' : 'mosque_public.print.board') }}</a>@endif
            @if ($account->isDraft())
                @if (! $over)<p class="card text-sm text-amber-900">{{ __('mosque_public.month_running', ['date' => \App\Modules\MosquePublic\Support\Months::lastDay($account->ym())]) }}</p>
                @elseif (! $mayApprove)<p class="card text-sm text-gray-700">{{ __('mosque_public.approve.waiting') }}</p>
                @elseif (! $stale)
                    <form method="POST" action="{{ route('panel.mosque_public.approve', $account) }}" class="card space-y-4" novalidate>
                        @csrf<input type="hidden" name="seen" value="{{ $seal }}">
                        <div><h2 class="font-semibold">{{ __('mosque_public.approve.title') }}</h2><p class="text-sm text-gray-600">{{ __('mosque_public.approve.intro') }}</p></div>
                        <x-form.date name="decided_on" :label="__('mosque_public.fields.decided_on')" :help="__('mosque_public.help.decided_on')" required />
                        <fieldset><legend class="label">{{ __('mosque_public.fields.posts') }}</legend><p class="help">{{ __($posts === [] ? 'mosque_public.help.no_committee' : 'mosque_public.help.posts') }}</p>
                            {{ TickBox::mark('posts') }}
                            <div class="mt-2 grid gap-2 sm:grid-cols-2">@foreach ($posts as $key => $label)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2.5"><input type="checkbox" name="posts[]" value="{{ $key }}" class="h-4 w-4 accent-emerald-600" @checked(in_array((string) $key, $picked, true))> {{ $label }}</label>@endforeach</div>
                            @error('posts')<p class="error">{{ $message }}</p>@enderror</fieldset>
                        <x-form.text name="post_words" :label="__('mosque_public.fields.post_words')" :help="__('mosque_public.help.post_words')" maxlength="150" />
                        @if ($own)<x-form.checkbox name="self" :label="__('mosque_public.approve.self')" />@endif
                        <button type="submit" class="btn-primary w-full justify-center py-3 text-base">{{ __('mosque_public.approve.button') }}</button>
                    </form>
                @endif
                @if ($mayPrepare)<form method="POST" action="{{ route('panel.mosque_public.drop', $account) }}">@csrf<button class="btn-link">{{ __('mosque_public.drop.button') }}</button></form>@endif
            @elseif ($account->isPublished() && $mayApprove)
                <form method="POST" action="{{ route('panel.mosque_public.withdraw', $account) }}" class="card space-y-3" novalidate>
                    @csrf<h2 class="font-semibold">{{ __('mosque_public.withdraw.title') }}</h2>
                    <x-form.text name="reason" :label="__('mosque_public.fields.reason')" :help="__('mosque_public.help.reason')" maxlength="200" required />
                    <button class="btn-secondary w-full justify-center py-3">{{ __('mosque_public.withdraw.button') }}</button>
                </form>
            @elseif (filled($account->close_reason))<p class="card text-sm text-gray-700">{{ __('mosque_public.who.reason', ['reason' => $account->close_reason]) }}</p>
            @endif
        </div>
    </div>
</x-layouts.panel>
