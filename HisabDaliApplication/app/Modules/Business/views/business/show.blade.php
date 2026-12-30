{{--
    M02.01 Business details (PG-W21 "ব্যবসার তথ্য", app PG-A61): the open
    business at a glance, its settings, and the person's other businesses
    with "নতুন ব্যবসা". The type can't change after creation (FR-M02.01-06).
--}}
@php
    use App\Support\Display;
    use App\Support\Site\Upazilas;
    use App\Support\Site\Locations;
    $en = app()->getLocale() === 'en';
    $place = Upazilas::label($business->district, $business->upazila).', '.(Locations::district($business->district)[$en ? 'en' : 'bn'] ?? $business->district);
    $days = $business->trialDaysLeft();
@endphp

<x-layouts.panel :title="__('business.title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold">{{ __('business.title') }}</h1>
            <p class="text-sm text-gray-600 mt-1 max-w-2xl">{{ __('business.intro') }}</p>
        </div>
        @allowed('core.business.profile.update')
        <a href="{{ route('panel.business.edit') }}" class="btn-primary">@include('site.partials.icon', ['name' => 'cog', 'class' => 'h-4 w-4']) {{ __('business.edit') }}</a>
        @endallowed
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-4">
            {{-- Profile card --}}
            <section class="card p-0 overflow-hidden" aria-labelledby="profile-title">
                <div class="bg-gradient-to-r from-emerald-600 to-teal-600 px-5 py-5 text-white flex items-center gap-4">
                    <span class="h-14 w-14 shrink-0 rounded-2xl bg-white/15 grid place-items-center text-3xl" aria-hidden="true">{{ $type['icon'] ?? '🏪' }}</span>
                    <div class="min-w-0">
                        <h2 id="profile-title" class="text-lg sm:text-xl font-semibold truncate">{{ $business->name }}</h2>
                        <p class="text-sm text-emerald-50">{{ $type ? ($en ? $type['en'] : $type['bn']) : $business->type }} · {{ $place }}</p>
                    </div>
                </div>
                <dl class="grid sm:grid-cols-2 gap-x-6 gap-y-4 p-5 text-sm">
                    <div>
                        <dt class="text-gray-500">{{ __('business.fields.type') }}</dt>
                        <dd class="font-medium mt-0.5">{{ $type ? ($en ? $type['en'] : $type['bn']) : $business->type }} <span class="block text-xs text-gray-500 font-normal">{{ __('business.type_fixed') }}</span></dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">{{ __('business.fields.area') }}</dt>
                        <dd class="font-medium mt-0.5">{{ $place }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">{{ __('business.fields.address') }}</dt>
                        <dd class="font-medium mt-0.5">{{ $business->address ?: __('business.none') }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">{{ __('business.fields.gps') }}</dt>
                        <dd class="font-medium mt-0.5">{{ $business->lat ? Display::number($business->lat.', '.$business->lng) : __('business.none') }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">{{ __('business.fields.owner') }}</dt>
                        <dd class="font-medium mt-0.5">{{ $business->owner?->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">{{ __('business.fields.started') }}</dt>
                        <dd class="font-medium mt-0.5">{{ Display::day($business->created_at) }}</dd>
                    </div>
                </dl>
                <div class="grid grid-cols-3 border-t border-gray-100 text-center text-sm">
                    @allowed('core.business.member.view')<a href="{{ route('panel.staff.index') }}" class="py-3 hover:bg-gray-50">@else<div class="py-3">@endallowed<span class="block text-lg font-semibold">{{ Display::number($counts['staff']) }}</span><span class="text-gray-500">{{ __('business.count_staff') }}</span>@allowed('core.business.member.view')</a>@else</div>@endallowed
                    <div class="py-3 border-x border-gray-100"><span class="block text-lg font-semibold">{{ Display::number($counts['modules']) }}</span><span class="text-gray-500">{{ __('business.count_modules') }}</span></div>
                    <div class="py-3"><span class="block text-lg font-semibold">{{ $days !== null ? Display::number($days) : '—' }}</span><span class="text-gray-500">{{ __('business.count_trial') }}</span></div>
                </div>
            </section>

            {{-- Settings (FR-M02.01-04) --}}
            <section class="card" aria-labelledby="settings-title">
                <h2 id="settings-title" class="font-semibold">{{ __('business.settings_title') }}</h2>
                <ul class="mt-3 divide-y divide-gray-100 text-sm">
                    <li class="flex items-center justify-between gap-3 py-2.5">
                        <span>{{ __('business.fields.document_language') }}<span class="block text-xs text-gray-500">{{ __('business.help.document_language') }}</span></span>
                        <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium shrink-0">{{ __('business.languages.'.$business->setting('document_language')) }}</span>
                    </li>
                    @foreach (['reversal_needs_owner_approval', 'low_stock_alert'] as $key)
                        <li class="flex items-center justify-between gap-3 py-2.5">
                            <span>{{ __('business.fields.'.$key) }}<span class="block text-xs text-gray-500">{{ __('business.help.'.$key) }}</span></span>
                            <span @class(['rounded-full px-2.5 py-1 text-xs font-medium shrink-0', 'bg-emerald-100 text-emerald-800' => $business->setting($key), 'bg-gray-100 text-gray-600' => ! $business->setting($key)])>{{ $business->setting($key) ? __('business.on') : __('business.off') }}</span>
                        </li>
                    @endforeach
                    {{-- M04.03 unit values: মণ, বিঘা, কাঠা for this business --}}
                    <li class="py-2.5">
                        <a href="{{ route('panel.unit_values.index') }}" class="flex items-center justify-between gap-3 hover:text-emerald-700">
                            <span>{{ __('business.unit_values') }}<span class="block text-xs text-gray-500">{{ __('business.help.unit_values') }}</span></span>
                            <span class="text-xs font-medium text-emerald-700 shrink-0">{{ __('business.open') }} →</span>
                        </a>
                    </li>
                </ul>
            </section>
            @include('qr_codes::partials.button', ['record' => $business])
        </div>

        {{-- Your businesses (one person, several businesses: M02.01) --}}
        <aside class="card h-fit" aria-labelledby="mine-title">
            <div class="flex items-center justify-between gap-2">
                <h2 id="mine-title" class="font-semibold">{{ __('business.mine_title') }}</h2>
                <span class="text-xs text-gray-500">{{ __('business.mine_count', ['count' => Display::number($others->count()), 'max' => Display::number($max)]) }}</span>
            </div>
            <ul class="mt-3 space-y-2">
                @foreach ($others as $membership)
                    @php $current = $membership->business_id === $business->getKey(); @endphp
                    <li @class(['flex items-center gap-3 rounded-xl border p-3', 'border-emerald-300 bg-emerald-50/60' => $current, 'border-gray-200' => ! $current])>
                        <span class="h-9 w-9 shrink-0 rounded-lg bg-white border border-gray-200 grid place-items-center font-semibold text-emerald-700">{{ mb_substr($membership->business->name, 0, 1) }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium truncate">{{ $membership->business->name }}</span>
                            <span class="block text-xs text-gray-500">{{ $membership->role?->optionLabel() }}</span>
                        </span>
                        @if ($current)
                            <span class="text-xs font-medium text-emerald-700 shrink-0">{{ __('business.open_now') }}</span>
                        @else
                            <form method="POST" action="{{ route('panel.switch') }}" class="shrink-0 w-16">@csrf<input type="hidden" name="business_id" value="{{ $membership->business_id }}"><button class="w-full rounded-lg border border-gray-300 bg-white px-2 py-1 text-xs font-medium hover:bg-gray-50">{{ __('business.open') }}</button></form>
                        @endif
                    </li>
                @endforeach
            </ul>
            <a href="{{ route('register.setup') }}" class="btn-secondary w-full justify-center mt-3">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('business.new') }}</a>
            <p class="help">{{ __('business.new_help') }}</p>
        </aside>
    </div>
</x-layouts.panel>
