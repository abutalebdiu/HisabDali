{{-- M62.04 A tailor with his own login: his pieces and his own sums only (/panel/tailor_wages/mine). Needs $party (null = the login is tied to nobody) and what TailorWageController::of gives. Added by hand (batch 38). --}}
<x-layouts.panel :title="__('tailor_wages.mine.title')">
    @include('tailor_measures::partials.nav', ['at' => 'mine'])
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('tailor_wages.mine.title') }}</h1>
    @if ($party === null)<p class="card max-w-3xl text-gray-600">{{ __('tailor_wages.mine.nobody') }}</p>
    @else
        @if ($salary)<p class="card mb-4 max-w-3xl text-sm">{{ __('tailor_wages.mine.salary') }}</p>@endif
        @include('tailor_wages::partials.figures')
        <div class="space-y-4">
            @include('tailor_wages::partials.hand', ['link' => false])
            @if ($plan['lines'] !== [])<section class="card max-w-3xl"><h2 class="font-semibold">{{ __('tailor_wages.ready') }}</h2>@include('tailor_wages::partials.due_lines', ['lines' => $plan['lines'], 'link' => false, 'most' => 50])</section>@endif
            @include('tailor_wages::partials.runs', ['links' => false, 'mayUndo' => false])
        </div>
    @endif
</x-layouts.panel>
