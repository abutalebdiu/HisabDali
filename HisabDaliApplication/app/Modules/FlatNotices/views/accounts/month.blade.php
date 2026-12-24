{{-- M50.05 One month: what the books say now, to be published, and its versions. Needs what MonthAccountController::month() gives. Added by hand (batch 31). --}}
@php use App\Modules\MosquePublic\Support\Months; use App\Support\Display; $w = fn (string $k, array $v = []) => __('flat_notices.account.'.$k, $v); $at = fn ($time) => Display::date($time?->copy()->timezone('Asia/Dhaka')); @endphp
<x-layouts.panel :title="$w('of_month', ['month' => Months::label($ym)])">
    <p class="mb-2 text-sm"><a href="{{ route('panel.flat_notices.accounts.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('of_month', ['month' => Months::label($ym)]) }}</h1>
    @foreach (['form', 'month', 'seen'] as $box)@error($box)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($published !== null)<p class="card mb-4 max-w-2xl text-sm"><a href="{{ route('panel.flat_notices.accounts.show', $published) }}" class="font-medium underline">{{ $w('there', ['n' => Display::number($published->version), 'date' => $at($published->published_at)]) }}</a> @if ($stale)<span class="block text-amber-800">{{ $w('stale_help') }}</span>@endif</p>@endif
    @if ($draft !== null && ($published === null || $stale))
        <section class="max-w-2xl"><h2 class="mb-1 font-semibold">{{ $w('look') }}</h2><p class="mb-2 text-sm text-gray-600">{{ $w('look_help') }}</p>
            @include('flat_notices::partials.account', ['account' => $draft, 'table' => 'card w-full !p-0 text-sm'])
            <form method="POST" action="{{ route('panel.flat_notices.accounts.publish', $ym) }}" class="card mt-4 space-y-4" novalidate>@csrf<input type="hidden" name="seen" value="{{ $seal }}">
                <x-form.textarea name="words" :label="__('flat_notices.fields.words')" :value="$last?->words" rows="3" maxlength="600" :help="$w('words_help')" />
                @if ($mayList && $draft->owing['flats'] > 0)<x-form.checkbox name="show_flats" :label="$w('show_flats')" :checked="false" :help="$w('show_flats_help')" />@endif
                <button type="submit" class="btn-primary w-full sm:w-auto">{{ $w('publish') }}</button></form></section>
    @elseif ($draft === null && $published === null)<p class="card max-w-2xl text-gray-600">{{ $w('empty') }}</p>@endif
    @if ($versions->isNotEmpty())<section class="card mt-4 max-w-2xl"><h2 class="font-semibold">{{ $w('history') }}</h2><ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($versions as $v)
        <li class="py-2"><a href="{{ route('panel.flat_notices.accounts.show', $v) }}" class="font-medium underline">{{ $w('version', ['n' => Display::number($v->version)]) }}</a> · {{ $v->stateLabel() }}<span class="block text-gray-600">{{ $w('who', ['who' => $v->publisher?->name ?? $w('somebody'), 'date' => $at($v->published_at)]) }}</span>@if (filled($v->close_reason))<span class="block text-gray-600">{{ $v->close_reason }}</span>@endif</li>@endforeach</ul></section>@endif
</x-layouts.panel>
