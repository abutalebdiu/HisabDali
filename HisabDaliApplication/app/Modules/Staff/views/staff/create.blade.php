{{--
    M02.02 Staff: add a staff member (FR-M02.02-01, -02), working with or without SMS (BN-08).
    Step 1 checks the mobile number. Step 2 depends on the result:
      account → only name and role; an invite waits on that account for "যোগ দিন". No password is asked.
      none    → name, role, and how they get in: a temporary password given in person
                (changed at first log in), or an invite that joins on its own when the number signs up.
    The SMS invite is optional and only with SMS balance (packs, M32.08, not built yet).
--}}
@php
    use App\Support\Access\StaffAccounts;
    use App\Support\Display;
    $business = \App\Support\Access\CurrentBusiness::get();
    $access = old('access', 'password');
    $ready = in_array($lookup, [StaffAccounts::ACCOUNT, StaffAccounts::NONE], true);
@endphp

<x-layouts.panel :title="__('staff.invite_title')">
    <a href="{{ route('panel.staff.index') }}" class="btn-link !px-0">← {{ __('ui.back_to_list') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1">{{ __('staff.invite_title') }}</h1>
    <p class="text-sm text-gray-600 mt-1 mb-4 max-w-2xl">{{ __('staff.check.intro') }}</p>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-4">
            {{-- Step 1: check the number. A GET form, so nothing is saved yet. --}}
            <form method="GET" action="{{ route('panel.staff.create') }}" class="card" novalidate>
                <p class="text-xs font-semibold uppercase text-emerald-700">{{ __('staff.check.step', ['n' => Display::number(1)]) }}</p>
                <label for="check_mobile" class="label mt-1">{{ __('staff.check.title') }}</label>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <input type="tel" id="check_mobile" name="mobile" value="{{ $typed }}" inputmode="tel" autocomplete="off" maxlength="20" placeholder="০১৭১২৩৪৫৬৭৮" required
                        @class(['input sm:flex-1', 'input-error' => $lookup === StaffAccounts::INVALID]) @if ($lookup === StaffAccounts::INVALID) aria-invalid="true" aria-describedby="check_mobile_error" @endif>
                    <button type="submit" class="btn-secondary justify-center">@include('site.partials.icon', ['name' => 'search', 'class' => 'h-4 w-4']) {{ __('staff.check.button') }}</button>
                </div>

                @if ($lookup === StaffAccounts::INVALID)
                    <p id="check_mobile_error" class="error">{{ __('staff.check.invalid') }}</p>
                @elseif ($lookup === null)
                    <p class="help">{{ __('staff.check.help') }}</p>
                @else
                    @php
                        $tone = ['account' => 'border-emerald-200 bg-emerald-50 text-emerald-900', 'none' => 'border-sky-200 bg-sky-50 text-sky-900', 'member' => 'border-amber-200 bg-amber-50 text-amber-900'][$lookup];
                        $icon = ['account' => 'user', 'none' => 'plus', 'member' => 'users'][$lookup];
                    @endphp
                    <div role="status" class="mt-3 flex gap-3 rounded-xl border p-3 {{ $tone }}">
                        <span class="mt-0.5 shrink-0">@include('site.partials.icon', ['name' => $icon, 'class' => 'h-5 w-5'])</span>
                        <div class="text-sm">
                            <p class="font-semibold">{{ __('staff.check.result.'.$lookup.'.title', ['mobile' => Display::number($membership->localMobile())]) }}</p>
                            <p class="mt-0.5">{{ __('staff.check.result.'.$lookup.'.body') }}</p>
                            @if ($lookup === StaffAccounts::MEMBER)
                                <a href="{{ route('panel.staff.index', ['q' => $membership->localMobile()]) }}" class="btn-link !px-0 mt-1 inline-block">{{ __('staff.check.result.member.link') }}</a>
                            @endif
                        </div>
                    </div>
                @endif
            </form>

            @if ($ready)
                {{-- Step 2: name, role and, for a new number only, how they get in. --}}
                <form method="POST" action="{{ route('panel.staff.store') }}" class="card" novalidate>
                    @csrf
                    <p class="text-xs font-semibold uppercase text-emerald-700 mb-2">{{ __('staff.check.step', ['n' => Display::number(2)]) }}</p>
                    @include('staff::staff._form')

                    @if ($lookup === StaffAccounts::NONE)
                        <fieldset class="mt-6">
                            <legend class="label">{{ __('staff.fields.access') }}</legend>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="relative block cursor-pointer">
                                    <input type="radio" name="access" value="password" class="peer sr-only" @checked($access === 'password')>
                                    <span class="block h-full rounded-xl border-2 border-gray-200 bg-white p-3 peer-checked:border-emerald-600 peer-checked:bg-emerald-50 peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-600/30">
                                        <span class="flex items-center gap-2 font-semibold">@include('site.partials.icon', ['name' => 'lock', 'class' => 'h-4 w-4 text-emerald-700']) {{ __('staff.access.password.title') }}</span>
                                        <span class="mt-1 block text-xs text-gray-600">{{ __('staff.access.password.body') }}</span>
                                    </span>
                                </label>
                                <label class="relative block cursor-pointer">
                                    <input type="radio" name="access" value="invite" class="peer sr-only" @checked($access === 'invite')>
                                    <span class="block h-full rounded-xl border-2 border-gray-200 bg-white p-3 peer-checked:border-emerald-600 peer-checked:bg-emerald-50 peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-600/30">
                                        <span class="flex items-center gap-2 font-semibold">@include('site.partials.icon', ['name' => 'clock', 'class' => 'h-4 w-4 text-emerald-700']) {{ __('staff.access.invite.title') }}</span>
                                        <span class="mt-1 block text-xs text-gray-600">{{ __('staff.access.invite.body') }}</span>
                                    </span>
                                </label>
                            </div>

                            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="temp_password" class="label">{{ __('staff.fields.temp_password') }}</label>
                                    <input type="password" id="temp_password" name="temp_password" minlength="8" maxlength="64" autocomplete="new-password"
                                        @class(['input', 'input-error' => $errors->has('temp_password')]) @error('temp_password') aria-invalid="true" aria-describedby="temp_password_error" @enderror>
                                    @error('temp_password')
                                        <p id="temp_password_error" class="error">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div>
                                    <label for="temp_password_confirmation" class="label">{{ __('staff.fields.temp_password_confirmation') }}</label>
                                    <input type="password" id="temp_password_confirmation" name="temp_password_confirmation" minlength="8" maxlength="64" autocomplete="new-password" class="input">
                                </div>
                            </div>
                            <p class="help">{{ __('staff.help.temp_password') }}</p>

                            <label class="mt-4 flex items-start gap-2 text-sm text-gray-500">
                                <input type="checkbox" name="send_sms" value="1" class="mt-0.5" @disabled($smsBalance < 1)>
                                <span>{{ __('staff.access.sms') }} <span class="block text-xs">{{ $smsBalance < 1 ? __('staff.access.sms_none') : __('staff.access.sms_left', ['count' => Display::number($smsBalance)]) }}</span></span>
                            </label>
                        </fieldset>
                    @endif

                    <div class="mt-6 flex flex-wrap gap-2">
                        <button type="submit" class="btn-primary">@include('site.partials.icon', ['name' => $lookup === StaffAccounts::ACCOUNT ? 'chat' : 'plus', 'class' => 'h-4 w-4']) {{ $lookup === StaffAccounts::ACCOUNT ? __('staff.send_invite') : __('staff.add_staff') }}</button>
                        <a href="{{ route('panel.staff.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
                    </div>
                </form>
            @endif
        </div>

        {{-- What happens next, for the case on screen. --}}
        <aside class="card h-fit" aria-labelledby="how-title">
            <h2 id="how-title" class="font-semibold flex items-center gap-2">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-5 w-5 text-emerald-700']) {{ __('staff.how.title') }}</h2>
            @if ($lookup === StaffAccounts::ACCOUNT)
                <p class="mt-2 text-sm text-gray-600">{{ __('staff.how.account_intro') }}</p>
                <div class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 text-sm">
                    <p class="font-semibold">{{ __('account.invites.line', ['business' => $business->name, 'role' => $roles[0]['name'] ?? '']) }}</p>
                    <div class="mt-2 flex gap-2"><span class="btn-secondary h-8 text-xs">{{ __('account.invites.decline') }}</span><span class="btn-primary h-8 text-xs">{{ __('account.invites.accept') }}</span></div>
                </div>
                <p class="help">{{ __('staff.how.account_safe') }}</p>
            @else
                <ol class="mt-3 space-y-3 text-sm">
                    @foreach (__('staff.how.steps') as $i => $step)
                        <li class="flex gap-3">
                            <span class="h-6 w-6 shrink-0 rounded-full bg-emerald-100 text-emerald-800 grid place-items-center text-xs font-semibold">{{ Display::number($i + 1) }}</span>
                            <span><span class="font-medium">{{ $step['title'] }}</span><span class="block text-xs text-gray-600">{{ $step['body'] }}</span></span>
                        </li>
                    @endforeach
                </ol>
                <p class="help mt-3">{{ __('staff.how.many_shops') }}</p>
            @endif
        </aside>
    </div>
</x-layouts.panel>
