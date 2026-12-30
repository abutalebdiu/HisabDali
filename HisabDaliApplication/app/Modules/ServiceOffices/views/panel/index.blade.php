{{-- M81.16 Offices that booked this provider. Needs $offices, $open (by office: count, left) and $terms (by office). Added by hand (batch 48). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $t = fn (string $k, array $v = []) => __('service_offices.panel.'.$k, $v); @endphp
<x-layouts.panel :title="$t('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $t('title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ $t('intro') }}</p>
    @if ($offices->isEmpty())
        <p class="card text-gray-600">{{ $t('empty') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($offices as $row)
                @php $owes = $open[(string) $row->id] ?? null; $term = $terms[(string) $row->id] ?? null; @endphp
                <li class="card flex flex-wrap items-center gap-3 text-sm"><p class="min-w-0 flex-1"><a href="{{ route('panel.service_offices.show', $row) }}" class="btn-link !px-0 font-medium">{{ $row->name }}</a> @if ($row->isChecked())@include('service_offices::partials.mark')@endif<span class="block text-gray-600">{{ __('service_offices.kinds.'.$row->kind) }}@if ($term && $term->state !== 'off') · {{ $t('monthly_'.$term->state) }}@endif</span></p>
                    <p class="font-semibold text-gray-900">{{ $owes ? $t('bills', ['count' => Display::number($owes['count']), 'amount' => Money::show($owes['left'])]) : $t('none') }}</p></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $offices->links() }}</div>
    @endif
</x-layouts.panel>
