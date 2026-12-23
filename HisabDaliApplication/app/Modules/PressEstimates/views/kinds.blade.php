{{-- M46.02 The first question of an estimate: what is printed. Added by hand (batch 28). --}}
<x-layouts.panel :title="__('press_estimates.new')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.press_estimates.index') }}" class="btn-link !px-0">← {{ __('press_estimates.title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('press_estimates.which') }}</h1>
    <div class="grid max-w-3xl grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach (\App\Modules\PressEstimates\Models\PressEstimate::KINDS as $kind)<a href="{{ route('panel.press_estimates.create', array_filter(['kind' => $kind, 'party' => request()->query('party')])) }}" class="card flex min-h-20 items-center justify-center text-center font-medium hover:border-emerald-600">{{ __('press_estimates.kinds.'.$kind) }}</a>@endforeach
    </div>
</x-layouts.panel>
