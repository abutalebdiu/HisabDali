{{-- M50.06 Settings of the gate book: days, the notice, the role of the guard, off. Needs $business, $may. Added by hand (batch 51). --}}
<x-layouts.panel :title="__('gate_book.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('gate_book.settings.title') }}</h1>
    @include('gate_book::partials.nav', ['at' => 'settings'])
    <section class="card mb-5 max-w-2xl">@include('gate_book::partials.settings_form', ['button' => __('gate_book.settings.save')])</section>
    @include('gate_book::partials.notice')
    <section class="card mb-5 max-w-2xl"><h2 class="font-semibold">{{ __('gate_book.settings.guard_title') }}</h2><p class="mt-1 text-sm text-gray-700">{{ __('gate_book.settings.guard', ['role' => __('gate_book.role')]) }}</p>
        @allowed('core.business.member.view')<p class="mt-2"><a href="{{ route('panel.staff.index') }}" class="btn-link !px-0">{{ __('gate_book.settings.guard_link') }}</a></p>@endallowed</section>
    <details class="card max-w-2xl"><summary class="cursor-pointer font-medium text-red-700">{{ __('gate_book.settings.close_title') }}</summary>
        <form method="POST" action="{{ route('panel.gate_book.close') }}" class="mt-3 space-y-3">@csrf
            <p class="text-sm text-gray-700">{{ __('gate_book.settings.close_help') }}</p>
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="wipe" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300"> {{ __('gate_book.settings.wipe') }}</label>
            <button type="submit" class="btn-danger">{{ __('gate_book.settings.close') }}</button>
        </form>
    </details>
</x-layouts.panel>
