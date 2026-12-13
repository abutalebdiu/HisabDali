{{--
    M01.04 আমার ব্যবসা (PG-A14 in the app; PG-W02 on the web, /account/businesses). Added by hand.
    Every business with an active membership: name, kind, the person's role, "এখন খোলা" on the open
    one and "খুলুন" (panel.switch: the role of that business applies from the next page). 25 a page.
    Open invites and "নতুন ব্যবসা" (M02.01); with no business, only those (§9 Empty data).
    "সব ব্যবসা মিলিয়ে" opens the read-only combined summary. One card per business on a phone,
    a table on wider screens.
--}}
@php
    $en = app()->getLocale() === 'en';
    $roleName = fn (array $r) => $r['role_key'] === 'custom' && $r['role_name_bn'] === '' ? __('my_businesses.roles.custom') : ($en ? $r['role_name_en'] : $r['role_name_bn']);
@endphp

<x-layouts.site :title="__('my_businesses.title')">
    @include('site.partials.page-head', ['heading' => __('my_businesses.title'), 'intro' => __('my_businesses.intro'), 'parent' => [__('profile.back'), route('account.home')]])

    <section class="mx-auto max-w-4xl px-4 py-8">
        @include('profile::partials.nav', ['active' => 'businesses'])

        <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('account.businesses.summary') }}" class="btn-secondary h-10">{{ __('my_businesses.summary_link') }}</a>
            <a href="{{ route('register.setup') }}" class="btn-primary h-10">{{ __('my_businesses.new_business') }}</a>
        </div>

        @if ($invites->isNotEmpty())
            <section class="mt-5 rounded-2xl border border-emerald-200 bg-emerald-50 p-4">
                <h2 class="font-bold text-gray-900">{{ __('my_businesses.invites') }}</h2>
                <ul class="mt-2 space-y-1 text-sm text-gray-800">
                    @foreach ($invites as $invite)
                        <li>{{ __('my_businesses.invite_line', ['business' => $invite->business?->name, 'role' => $invite->role?->optionLabel()]) }}</li>
                    @endforeach
                </ul>
                <a href="{{ route('account.home') }}" class="mt-3 inline-block text-sm font-medium text-emerald-700 hover:underline">{{ __('my_businesses.see_invites') }}</a>
            </section>
        @endif

        @if ($rows === [])
            <p class="card mt-5 text-gray-600">{{ __('my_businesses.empty') }}</p>
        @else
            {{-- Phone: one card per business --}}
            <ul class="mt-5 space-y-3 sm:hidden">
                @foreach ($rows as $row)
                    <li class="card !p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-gray-900">{{ $row['name'] }}</p>
                                <p class="text-xs text-gray-500">{{ $en ? $row['business_type_en'] : $row['business_type_bn'] }}</p>
                            </div>
                            <span class="whitespace-nowrap rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700 ring-1 ring-inset ring-gray-200">{{ $roleName($row) }}</span>
                        </div>
                        @if ($row['is_current'])
                            <p class="mt-3 rounded-lg bg-emerald-50 px-3 py-2 text-center text-sm font-medium text-emerald-700">{{ __('my_businesses.open_now') }}</p>
                        @else
                            <form method="POST" action="{{ route('panel.switch') }}" class="mt-3">
                                @csrf
                                <input type="hidden" name="business_id" value="{{ $row['id'] }}">
                                <button type="submit" class="btn-primary h-10 w-full justify-center">{{ __('my_businesses.open') }}</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>

            {{-- Wider screens: table --}}
            <div class="card mt-5 hidden overflow-x-auto p-0 sm:block">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('my_businesses.business') }}</th>
                            <th>{{ __('my_businesses.type') }}</th>
                            <th>{{ __('my_businesses.role') }}</th>
                            <th class="text-right"><span class="sr-only">{{ __('ui.actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td class="font-medium text-gray-900">{{ $row['name'] }}@if ($row['is_owner'])<span class="ml-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700 ring-1 ring-inset ring-emerald-200">{{ __('my_businesses.owner') }}</span>@endif</td>
                                <td class="text-sm text-gray-600">{{ $en ? $row['business_type_en'] : $row['business_type_bn'] }}</td>
                                <td class="text-sm text-gray-700">{{ $roleName($row) }}</td>
                                <td class="text-right whitespace-nowrap">
                                    @if ($row['is_current'])
                                        <span class="text-xs font-medium text-emerald-700">{{ __('my_businesses.open_now') }}</span>
                                    @else
                                        <form method="POST" action="{{ route('panel.switch') }}">
                                            @csrf
                                            <input type="hidden" name="business_id" value="{{ $row['id'] }}">
                                            <button type="submit" class="btn-link">{{ __('my_businesses.open') }}</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $memberships->links() }}</div>
        @endif
    </section>
</x-layouts.site>
