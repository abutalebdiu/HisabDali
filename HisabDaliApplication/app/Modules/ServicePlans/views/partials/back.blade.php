{{-- M81.16 After an early end: what was worked out, the same for both. Needs $c. Added by hand (batch 48). --}}
@php use App\Modules\Ledger\Support\Money; $b = fn (string $key, array $fill = []) => __('service_contracts.back.'.$key, $fill); @endphp
<dl class="space-y-1 text-sm">
    <div class="flex justify-between gap-4"><dt class="text-gray-600">{{ $b('paid') }}</dt><dd class="tabular-nums">{{ Money::show($c->paid()) }}</dd></div>
    <div class="flex justify-between gap-4"><dt class="text-gray-600">{{ $b('worked') }}</dt><dd class="tabular-nums">{{ Money::show($c->worked()) }}</dd></div>
    <div class="flex justify-between gap-4 border-t border-gray-100 pt-1"><dt class="font-medium">{{ $b('figure') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show((int) $c->back_worked_paisa) }}</dd></div>
</dl>
<p class="mt-3 text-sm">
    @if ($c->settled_at){{ $c->back_paisa > 0 ? $b('given', ['sum' => Money::show($c->back_paisa), 'method' => __('service_contracts.methods.'.($c->back_method ?? 'cash'))]) : $b('nothing') }} {{ $b('settled') }}
    @elseif ($c->back_paisa === null){{ $b('wait_provider') }}
    @else<b>{{ $b('offered', ['sum' => Money::show($c->back_paisa)]) }}</b> @if ($c->back_agreed_at){{ $b('agreed') }}@elseif ($c->back_paisa < $c->back_worked_paisa){{ $b('wait_buyer') }}@endif @endif
</p>
