{{-- M67.02 All that was made in some days. Needs $batches, $period, $money. Added by hand (batch 40). --}}
@php use App\Support\Access\Access; $keep = $period->query(); @endphp
<x-layouts.panel :title="__('bake_batches.list_title')">
    <a href="{{ route('panel.bake_batches.index') }}" class="btn-link !px-0">← {{ __('bake_batches.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('bake_batches.list_title') }}</h1>
    @include('bake_goods::partials.period', ['url' => route('panel.bake_batches.list'), 'keep' => []])
    <div class="max-w-3xl">
        @include('bake_batches::partials.rows', ['batches' => $batches, 'money' => $money, 'none' => __('bake_batches.none_then'), 'days' => true])
        <div class="mt-4">{{ $batches->links() }}</div>
        <p class="mt-4 flex flex-wrap gap-x-5 text-sm"><a class="btn-link !px-0" href="{{ route('panel.bake_batches.print', $keep) }}">{{ __('bake_batches.paper.print') }}</a>@if (Access::allows('core.report.report.export'))<a class="btn-link !px-0" href="{{ route('panel.bake_batches.export', $keep) }}">{{ __('bake_batches.paper.excel') }}</a>@endif</p>
    </div>
</x-layouts.panel>
