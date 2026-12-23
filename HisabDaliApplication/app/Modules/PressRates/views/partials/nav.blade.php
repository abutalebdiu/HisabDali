{{-- M46 Links between the pages of a printing press. Needs $at (estimates, jobs, steps, proofs, deliveries, stock, outside, rates). Added by hand (batch 28). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter([
        'jobs' => Access::allows('service.press.job.view') ? 'panel.press_jobs.index' : null,
        'steps' => Access::allows('service.press.job.view') ? 'panel.press_steps.index' : null,
        'proofs' => Access::allows('service.press.job.view') ? 'panel.press_proofs.index' : null,
        'deliveries' => Access::allows('service.press.job.view') ? 'panel.press_deliveries.index' : null,
        'stock' => Access::allows('service.press.stock.view') ? 'panel.press_stock.index' : null,
        'outside' => Access::allows('service.press.outside.view') ? 'panel.press_outside.index' : null,
        'estimates' => Access::allows('service.press.estimate.view') ? 'panel.press_estimates.index' : null,
        'rates' => Access::allows('service.press.rate.manage') ? 'panel.press_rates.index' : null,
    ], fn ($route) => $route !== null && Route::has($route));
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('press_rates.nav.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('press_rates.nav.'.$key) }}</a>
    @endforeach
</nav>
