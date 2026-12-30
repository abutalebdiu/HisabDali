{{--
    M02.02 Staff: one person, with what can be done next: change role,
    resend or cancel an invite, stop their work, or invite them again.
--}}
@php
    use App\Models\Membership;
    use App\Support\Display;

    $locked = $membership->isOwner() || ($membership->user_id && $membership->user_id === auth()->id());
    $resendsLeft = config('hisabdali.staff.max_resends') - (int) $membership->invite_resend_count;
    $summary = collect($roles)->firstWhere('id', $membership->role_id);
@endphp

<x-layouts.panel :title="$membership->name">
    <a href="{{ route('panel.staff.index') }}" class="btn-link !px-0">← {{ __('ui.back_to_list') }}</a>

    <div class="mt-2 grid gap-4 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            <div class="flex flex-wrap items-center gap-3">
                <span class="h-14 w-14 rounded-full bg-emerald-100 text-emerald-800 grid place-items-center text-xl font-semibold">{{ mb_substr($membership->name, 0, 1) }}</span>
                <div class="min-w-0 flex-1">
                    <h1 class="text-xl font-semibold">{{ $membership->name }}</h1>
                    <div class="mt-1">@include('staff::staff.partials.badge')</div>
                </div>
                @if (! $locked && $membership->status !== Membership::REMOVED)
                    @allowed('core.business.member.update')
                    <a href="{{ route('panel.staff.edit', $membership) }}" class="btn-secondary">{{ __('ui.edit') }}</a>
                    @endallowed
                @endif
            </div>

            <dl class="mt-5 grid gap-x-6 gap-y-3 sm:grid-cols-[10rem_1fr] text-sm">
                <dt class="text-gray-500">{{ __('staff.fields.mobile') }}</dt>
                <dd class="font-medium">{{ Display::number($membership->localMobile()) }}</dd>
                <dt class="text-gray-500">{{ __('staff.fields.role_id') }}</dt>
                <dd>
                    <span class="font-medium">{{ $membership->role?->optionLabel() }}</span>
                    @if ($summary)
                        <span class="block text-xs text-gray-500 mt-0.5">{{ $summary['about'] }}</span>
                    @endif
                </dd>
                @if ($membership->status === Membership::INVITED)
                    <dt class="text-gray-500">{{ __('staff.fields.status') }}</dt>
                    <dd>{{ $membership->inviteExpired() ? __('staff.expired_note') : __('staff.expires', ['date' => Display::date($membership->invite_expires_at)]) }}</dd>
                @endif
                @if ($membership->joined_at)
                    <dt class="text-gray-500">{{ __('staff.filters.active') }}</dt>
                    <dd>{{ __('staff.joined', ['date' => Display::date($membership->joined_at)]) }}</dd>
                @endif
                @if ($membership->inviter)
                    <dt class="text-gray-500">{{ __('staff.filters.invited') }}</dt>
                    <dd>{{ __('staff.invited_by', ['name' => $membership->inviter->name]) }}</dd>
                @endif
                @if ($membership->status === Membership::REMOVED)
                    <dt class="text-gray-500">{{ __('staff.filters.removed') }}</dt>
                    <dd>
                        {{ __('staff.stopped_on', ['date' => Display::date($membership->removed_at)]) }}
                        @if ($membership->removed_reason)
                            <span class="block text-gray-600 mt-0.5">“{{ $membership->removed_reason }}”</span>
                        @endif
                    </dd>
                @endif
            </dl>

            @if ($locked)
                <p class="mt-5 text-sm text-gray-500 flex items-center gap-2">@include('site.partials.icon', ['name' => 'lock', 'class' => 'h-4 w-4']) {{ __('staff.owner_locked') }}</p>
            @endif
        </section>

        @unless ($locked)
            <aside class="card h-fit space-y-3">
                @if ($membership->status === Membership::INVITED)
                    @allowed('core.business.member.create')
                    <form method="POST" action="{{ route('panel.staff.resend', $membership) }}">
                        @csrf
                        <button type="submit" class="btn-primary w-full justify-center" @disabled($resendsLeft <= 0)>@include('site.partials.icon', ['name' => 'chat', 'class' => 'h-4 w-4']) {{ __('staff.resend') }}</button>
                        @if ($resendsLeft > 0)@include('staff::staff.partials.sms_tick', ['for' => $membership])@endif
                        <p class="help text-center">{{ $resendsLeft > 0 ? __('staff.resend_left', ['count' => Display::number($resendsLeft)]) : __('staff.resend_limit', ['max' => Display::number(config('hisabdali.staff.max_resends'))]) }}</p>
                    </form>
                    @include('staff::staff.partials.sms_copy')
                    @endallowed
                    @allowed('core.business.member.delete')
                    <form method="POST" action="{{ route('panel.staff.destroy', $membership) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-secondary w-full justify-center text-red-700">{{ __('staff.cancel_invite') }}</button>
                    </form>
                    @endallowed
                @elseif ($membership->status === Membership::ACTIVE)
                    @allowed('core.business.member.delete')
                    <details class="group">
                        <summary class="btn-secondary w-full justify-center text-red-700 list-none cursor-pointer">{{ __('staff.stop') }}</summary>
                        <form method="POST" action="{{ route('panel.staff.destroy', $membership) }}" class="mt-3 rounded-lg border border-red-200 bg-red-50 p-3">
                            @csrf
                            @method('DELETE')
                            <p class="font-medium text-red-800">{{ __('staff.stop_title', ['name' => $membership->name]) }}</p>
                            <p class="text-sm text-red-800/80 mt-1">{{ __('staff.stop_effect') }}</p>
                            <div class="mt-3"><x-form.text name="reason" :label="__('staff.stop_reason')" maxlength="250" /></div>
                            <button type="submit" class="btn-danger mt-3 w-full justify-center">{{ __('staff.stop') }}</button>
                        </form>
                    </details>
                    @endallowed
                @else
                    @allowed('core.business.member.create')
                    <form method="POST" action="{{ route('panel.staff.restore', $membership) }}">
                        @csrf
                        <button type="submit" class="btn-primary w-full justify-center">{{ __('staff.invite_again') }}</button>
                        @include('staff::staff.partials.sms_tick', ['for' => $membership])
                    </form>
                    @endallowed
                @endif
            </aside>
        @endunless

        {{-- M34.01 Papers of this staff member (appointment letter, NID copy). --}}
        <div class="lg:col-span-2">
            @include('documents::partials.attached', ['owner' => $membership, 'only' => 'papers'])
        </div>
    </div>
</x-layouts.panel>
