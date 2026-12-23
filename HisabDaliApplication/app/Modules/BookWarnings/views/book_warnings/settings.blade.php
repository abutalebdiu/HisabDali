{{-- M36.06 What the business wants to hear about, how strict, and what it asked to hear no more (/panel/book_warnings/settings). Needs $settings, $topics, $mutes, $names (id => words). Added by hand (batch 24). --}}
@php use App\Modules\BookWarnings\Support\WarningSettings; use App\Support\Display; @endphp
<x-layouts.panel :title="__('book_warnings.settings.title')">
    <a href="{{ route('panel.book_warnings.index') }}" class="btn-link !px-0 text-sm">← {{ __('book_warnings.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('book_warnings.settings.title') }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('book_warnings.settings.intro') }}</p>
    <form method="POST" action="{{ route('panel.book_warnings.settings.save') }}" class="max-w-2xl space-y-4" novalidate>
        @csrf @method('PUT')
        <section class="card" aria-labelledby="topics-title">
            <h2 id="topics-title" class="font-semibold">{{ __('book_warnings.settings.topics') }}</h2>
            @foreach ($topics as $t)<x-form.checkbox :name="$t" :label="__('book_warnings.topics.'.$t)" :help="__('book_warnings.watched.'.$t)" :checked="(bool) $settings[$t]" />@endforeach
        </section>
        <section class="card">
            <fieldset>
                <legend class="font-semibold">{{ __('book_warnings.fields.level') }}</legend>
                <div class="mt-2 grid gap-2 sm:grid-cols-3">
                    @foreach (WarningSettings::LEVELS as $level)
                        <label class="flex cursor-pointer items-start gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm">
                            <input type="radio" name="level" value="{{ $level }}" class="mt-1 h-4 w-4 border-gray-300 text-emerald-600" @checked(old('level', $settings['level']) === $level)>
                            <span><span class="font-medium">{{ __('book_warnings.levels.'.$level) }}</span><span class="block text-xs text-gray-600">{{ __('book_warnings.level_help.'.$level) }}</span></span>
                        </label>
                    @endforeach
                </div>
                @error('level')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
        </section>
        <section class="card">
            <x-form.checkbox name="notice" :label="__('book_warnings.fields.notice')" :help="__('book_warnings.settings.notice_help')" :checked="(bool) $settings['notice']" />
        </section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>

    @if ($mutes->isNotEmpty())
        <section class="card mt-4 max-w-2xl" aria-labelledby="mutes-title">
            <h2 id="mutes-title" class="font-semibold">{{ __('book_warnings.settings.mutes') }}</h2>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                @foreach ($mutes as $m)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span class="min-w-0 break-words">{{ $names[(string) $m->getKey()] }}<span class="block text-xs text-gray-500">{{ __('book_warnings.settings.until', ['day' => Display::date($m->until), 'name' => (string) $m->creator?->name]) }}</span></span>
                        <form method="POST" action="{{ route('panel.book_warnings.unmute', $m->getKey()) }}">@csrf @method('DELETE')<button type="submit" class="btn-secondary !px-3 !py-1.5">{{ __('book_warnings.settings.unmute') }}</button></form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.panel>
