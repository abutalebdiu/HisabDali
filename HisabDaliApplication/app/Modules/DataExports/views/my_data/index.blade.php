{{--
    M26.07 "আমার তথ্য" (PG-W24, /account/my-data). Written by hand, in the style of the other
    account security pages: the personal card ("তৈরি করুন", the last 5 files with status, size,
    expiry and per-part download), then one line per business the person owns with a link to its
    whole-business page on the panel. No permission and no code for a personal copy.
--}}
<x-layouts.site :title="__('data_exports.my.title')">
    @include('site.partials.page-head', ['heading' => __('data_exports.my.title'), 'intro' => __('data_exports.my.intro'), 'parent' => [__('data_exports.my.back'), route('account.home')]])

    <section class="mx-auto max-w-4xl px-4 py-8">
        @include('account_security::partials.security_nav', ['active' => 'my_data'])
        @include('account_security::partials.flash')

        <div class="card mt-5">
            <h2 class="text-lg font-semibold text-gray-900">{{ __('data_exports.my.personal_title') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('data_exports.my.personal_help') }}</p>
            <p class="mt-1 text-xs text-gray-500">{{ __('data_exports.my.snapshot_note') }}</p>

            @if ($open)
                <p class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">{{ __('data_exports.msg.already_running') }}</p>
            @else
                <form method="POST" action="{{ route('account.data_exports.store') }}" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                    @csrf
                    <label class="block sm:w-48">
                        <span class="text-sm text-gray-700">{{ __('data_exports.fields.language') }}</span>
                        <select name="language" class="input mt-1">
                            @foreach (__('data_exports.options.language') as $key => $label)
                                <option value="{{ $key }}" @selected(app()->getLocale() === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn-primary h-11 justify-center">{{ __('data_exports.my.make') }}</button>
                </form>
            @endif

            @include('data_exports::partials._list', ['exports' => $exports, 'linkRoute' => 'account.data_exports.link', 'cancelRoute' => 'account.data_exports.cancel'])
        </div>

        @if ($owned->isNotEmpty())
            <div class="card mt-5">
                <h2 class="text-lg font-semibold text-gray-900">{{ __('data_exports.my.owned_title') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('data_exports.my.owned_help') }}</p>
                <ul class="mt-3 divide-y divide-gray-100">
                    @foreach ($owned as $business)
                        <li class="flex items-center justify-between gap-3 py-3">
                            <span class="min-w-0 truncate text-sm font-medium text-gray-900">{{ $business->name }}</span>
                            {{-- Opens this business on the panel (panel.switch takes business_id and lands on the panel home; the page is in its menu). --}}
                            <a href="{{ route('panel.data_exports.index') }}" class="btn-secondary h-10 justify-center"
                               onclick="event.preventDefault(); document.getElementById('switch-{{ $business->getKey() }}').submit();">{{ __('data_exports.my.open_business') }}</a>
                            <form id="switch-{{ $business->getKey() }}" method="POST" action="{{ route('panel.switch') }}" class="hidden">
                                @csrf
                                <input type="hidden" name="business_id" value="{{ $business->getKey() }}">
                            </form>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>
</x-layouts.site>
