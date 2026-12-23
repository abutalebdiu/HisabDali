{{-- M42.03 A sold package on paper for the customer. Needs $layout, $title, $docNumber, $docDate, $package. Added by hand (batch 26). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $values = []) => __('salon_packages.'.$key, $values, $l); $n = fn ($v) => PrintLayout::num($layout, $v);
@endphp
@section('body')
    <p style="margin:4px 0"><strong>{{ $package->label($l) }}</strong></p>
    <p style="margin:2px 0">{{ $t('customer') }}: {{ $package->party->name }}</p>
    <table>
        @foreach ($package->lines as $line)<tr><td>{{ $line->service->label($l) }}</td><td class="num">{{ $t('left', ['left' => $n($line->left()), 'uses' => $n($line->uses)]) }}</td></tr>@endforeach
        <tr class="big"><td>{{ $t('price') }}</td><td class="num">{{ PrintLayout::money($layout, $package->price_paisa) }}</td></tr>
        <tr><td>{{ $t('ends_on') }}</td><td class="num">{{ $package->ends_on === null ? $t('no_end') : $n($package->ends_on->format('d-m-Y')) }}</td></tr>
    </table>
    <p style="margin-top:8px">{{ $t('print_note') }}</p>
@endsection
