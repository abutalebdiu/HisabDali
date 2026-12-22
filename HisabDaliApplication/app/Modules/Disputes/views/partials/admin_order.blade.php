{{-- M20.02 On HisabDali's page of an online order: its disputes. Needs $order. Added by hand (batch 16). --}}
@php $rows = App\Modules\Disputes\Support\Disputes::of($order); @endphp
@if ($rows->isNotEmpty())
    <section class="card text-sm">
        <h2 class="font-semibold">{{ __('dispute.admin.title') }}</h2>
        <ul class="mt-1 space-y-1">@foreach ($rows as $row)<li class="flex flex-wrap items-center gap-2"><span class="font-mono">@allowed('admin.dispute.view')<a href="{{ route('admin.disputes.show', $row->number) }}" class="text-indigo-700 hover:underline">{{ $row->number }}</a>@else{{ $row->number }}@endallowed</span> {{ $row->wantsLabel() }} @include('disputes::partials.state', ['dispute' => $row])</li>@endforeach</ul>
    </section>
@endif
