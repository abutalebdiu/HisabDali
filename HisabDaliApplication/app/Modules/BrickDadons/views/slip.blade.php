{{-- M72.03 The paper of a settling for both to sign, on the business's own print sheet. Never a mobile number. Needs what BrickDadonController::printSettling gives. Added by hand (batch 42). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\PrintTemplates\Support\PrintLayout; $l = $layout['language']; $t = fn (string $key) => __('brick_dadons.slip.'.$key, [], $l); @endphp
@section('tools')<a class="alt" href="{{ route('panel.brick_dadons.settling', $settling) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('stamp')@if ($settling->undone_at)<div class="stamp">{{ __('brick_dadons.settling.undone', [], $l) }}</div>@endif @endsection
@section('body')
    <p style="margin:2px 0">{{ $t('person') }}: <strong>{{ $settling->party?->name }}</strong></p><p style="margin:2px 0">{{ __('brick_dadons.paper.season', [], $l) }}: {{ $settling->season?->name }}</p>
    @include('brick_dadons::partials.figures', ['show' => fn (int $n) => PrintLayout::money($layout, $n)])
    @if ($settling->words)<p>{{ $t('more') }}: {{ $settling->words }}</p>@endif
    <div class="signatures"><div>{{ $t('sign_person') }}</div><div>{{ $t('sign_kiln') }}</div></div>
@endsection
