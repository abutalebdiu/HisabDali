{{-- M20.02 On a complaint at HisabDali: disputes about the same order, and the form to start one when words alone do not settle it. Needs $complaint with order. Added by hand (batch 16). --}}
@php
    use App\Modules\Disputes\Support\Disputes; use App\Modules\OrderReturns\Support\OrderReturns;
    $rows = Disputes::of($complaint->order);
    $basis = Disputes::basis($complaint->order, $complaint);
@endphp
@allowed('admin.dispute.view')
@if ($rows->isNotEmpty())
    <section class="card text-sm">
        <h2 class="font-semibold">{{ __('dispute.admin.title') }}</h2>
        <ul class="mt-1 space-y-1">@foreach ($rows as $row)<li class="flex flex-wrap items-center gap-2"><a href="{{ route('admin.disputes.show', $row->number) }}" class="font-mono text-indigo-700 hover:underline">{{ $row->number }}</a> {{ $row->wantsLabel() }} @include('disputes::partials.state', ['dispute' => $row])</li>@endforeach</ul>
    </section>
@endif
@if (is_array($basis))
    @allowed('admin.dispute.decide')
    <details id="dispute" class="card" @if ($errors->has('wants') || $errors->has('wants_amount') || $errors->has('lines.*')) open @endif>
        <summary class="cursor-pointer text-sm font-medium">{{ __('dispute.admin.open') }}</summary>
        <form method="POST" action="{{ route('admin.disputes.open', $complaint->number) }}" class="mt-3 space-y-3" novalidate>
            @csrf
            <p class="help">{{ __('dispute.admin.open_help') }}</p>
            @include('disputes::partials.wants', ['choices' => Disputes::choices($complaint->order, $basis['return']), 'most' => Disputes::most($complaint->order), 'left' => $basis['return'] === null && $complaint->order->isSold() ? OrderReturns::left($complaint->order) : [], 'lines' => $complaint->order->lines])
            @include('disputes::partials.words', ['id' => 'dispute', 'label' => __('dispute.admin.open_words'), 'photos' => false])
            <button type="submit" class="btn-secondary">{{ __('dispute.admin.open_do') }}</button>
        </form>
    </details>
    @endallowed
@endif
@endallowed
