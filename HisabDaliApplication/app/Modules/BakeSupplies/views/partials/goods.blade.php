{{-- M67.04 Goods of one stop in a line: given, came back, thrown away. Needs $goods (of SupplyBook::of), $items. No sums. Added by hand (batch 40). --}}
@php use App\Modules\CoreReports\Support\Fmt; @endphp
@if ($goods === [])<span class="text-gray-600">{{ __('bake_supplies.taken_back_all') }}</span>@endif
@foreach ($goods as $id => $g) @php $item = $items->get($id); $unit = (string) $item?->unitSymbol(); @endphp<span class="block">{{ $item?->name }}: {{ implode(', ', array_filter([$g['given'] > 0 ? __('bake_supplies.was.given', ['n' => Fmt::qty($g['given'], $unit)]) : null, $g['back'] > 0 ? __('bake_supplies.was.back', ['n' => Fmt::qty($g['back'], $unit)]) : null, $g['waste'] > 0 ? __('bake_supplies.was.waste', ['n' => Fmt::qty($g['waste'], $unit)]) : null])) }}</span>@endforeach
