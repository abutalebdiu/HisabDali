{{-- M24.01 Admin users: one admin, what they can do, authenticator, stop or restore. --}}
@php
    use App\Models\PlatformAdmin;
    use App\Support\Access\PlatformRoles;
    use App\Support\Display;

    $roleLabels = PlatformRoles::labels();
    $keyLabels = PlatformRoles::keys();
    $self = $platformAdmin->user_id === auth('admin')->id();
    $active = $platformAdmin->status === PlatformAdmin::ACTIVE;
@endphp

<x-layouts.admin :title="$platformAdmin->name">
    <a href="{{ route('admin.admins.index') }}" class="btn-link !px-0 !text-indigo-700">← {{ __('ui.back_to_list') }}</a>

    <div class="mt-2 grid gap-4 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            <div class="flex flex-wrap items-center gap-3">
                <span class="h-14 w-14 rounded-full bg-indigo-100 text-indigo-800 grid place-items-center text-xl font-semibold">{{ mb_substr($platformAdmin->name, 0, 1) }}</span>
                <div class="flex-1 min-w-0">
                    <h1 class="text-xl font-semibold">{{ $platformAdmin->name }}</h1>
                    <p class="text-sm text-gray-500">{{ Display::number($platformAdmin->localMobile()) }} · {{ __('admins.options.status.'.$platformAdmin->status) }}</p>
                </div>
                @if (! $self && $active)
                    @allowed('admin.admin_user.update')
                    <a href="{{ route('admin.admins.edit', $platformAdmin) }}" class="btn-secondary">{{ __('ui.edit') }}</a>
                    @endallowed
                @endif
            </div>

            <dl class="mt-5 grid gap-x-6 gap-y-3 sm:grid-cols-[10rem_1fr] text-sm">
                <dt class="text-gray-500">{{ __('admins.fields.roles') }}</dt>
                <dd class="flex flex-wrap gap-1">
                    @foreach ((array) $platformAdmin->roles as $role)
                        <span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-indigo-600 text-white' => $role === 'super', 'bg-indigo-50 text-indigo-700' => $role !== 'super'])>{{ $roleLabels[$role] ?? $role }}</span>
                    @endforeach
                </dd>
                <dt class="text-gray-500">{{ __('admins.mfa') }}</dt>
                <dd>{{ $mfa?->confirmed_at ? __('admins.mfa_linked').' · '.Display::date($mfa->confirmed_at) : __('admins.mfa_not_linked') }}</dd>
                <dt class="text-gray-500">{{ __('admins.last_login') }}</dt>
                <dd>{{ $platformAdmin->user?->last_login_at ? Display::date($platformAdmin->user->last_login_at) : '—' }}</dd>
                @if ($platformAdmin->grantedBy)
                    <dt class="text-gray-500">{{ __('admins.granted_by') }}</dt>
                    <dd>{{ $platformAdmin->grantedBy->name }}</dd>
                @endif
                @if ($platformAdmin->reason)
                    <dt class="text-gray-500">{{ __('admins.fields.reason') }}</dt>
                    <dd>{{ $platformAdmin->reason }}</dd>
                @endif
            </dl>

            <h2 class="mt-6 font-semibold">{{ __('admins.what_they_can') }}</h2>
            <ul class="mt-2 grid gap-1.5 sm:grid-cols-2 text-sm">
                @foreach ($platformAdmin->permissionKeys() as $key)
                    <li class="flex gap-2">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4 shrink-0 mt-0.5 text-indigo-600']) {{ $keyLabels[$key] ?? $key }}</li>
                @endforeach
            </ul>

            @if ($self)
                <p class="mt-5 text-sm text-gray-500 flex items-center gap-2">@include('site.partials.icon', ['name' => 'lock', 'class' => 'h-4 w-4']) {{ __('admins.not_self') }}</p>
            @endif
        </section>

        @unless ($self)
            <aside class="card h-fit space-y-3">
                @if ($active && $mfa?->confirmed_at)
                    @allowed('admin.admin_user.update')
                    <form method="POST" action="{{ route('admin.admins.reset_mfa', $platformAdmin) }}">
                        @csrf
                        <button type="submit" class="btn-secondary w-full justify-center">{{ __('admins.mfa_reset_button') }}</button>
                    </form>
                    @endallowed
                @endif
                @allowed('admin.admin_user.delete')
                <details>
                    <summary @class(['w-full justify-center list-none cursor-pointer', 'btn-secondary text-red-700' => $active, 'btn-primary !bg-indigo-600' => ! $active])>{{ $active ? __('admins.stop') : __('admins.restore') }}</summary>
                    <form method="POST" action="{{ route('admin.admins.destroy', $platformAdmin) }}" class="mt-3 space-y-3">
                        @csrf
                        @method('DELETE')
                        <x-form.text name="reason" :label="__('admins.fields.reason')" required minlength="10" maxlength="250" :help="__('admins.help.reason')" />
                        <button type="submit" @class(['w-full justify-center', 'btn-danger' => $active, 'btn-primary !bg-indigo-600' => ! $active])>{{ $active ? __('admins.stop') : __('admins.restore') }}</button>
                    </form>
                </details>
                @endallowed
            </aside>
        @endunless
    </div>
</x-layouts.admin>
