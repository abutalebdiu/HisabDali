{{-- M77.04 What each test takes on average, how many more the store is good for, and how use is written. Needs $tests, $supplies (by test id), $left, $mode. Added by hand (batch 45). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('health.diagnostic.test.manage'); $en = app()->getLocale() === 'en'; @endphp
<x-layouts.panel :title="__('diag_reagents.nav.tests')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('diag_reagents.nav.tests') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('diag_reagents.tests_intro') }}</p>
    @include('diag_reagents::partials.nav', ['at' => 'tests'])
    @if ($may)<form method="POST" action="{{ route('panel.diag_reagents.mode') }}" class="card mb-4 max-w-2xl space-y-2">@csrf @method('PUT')
        @include('dairy_cows::partials.radios', ['name' => 'use', 'label' => __('diag_reagents.mode.label'), 'options' => (array) __('diag_reagents.mode.options'), 'value' => $mode, 'required' => true])<button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form>@endif
    @if ($tests->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('diag_reagents.no_tests') }} @allowed('health.diagnostic.test.view')<a href="{{ route('panel.diag_tests.index') }}" class="btn-link !px-0 !py-0">{{ __('diag_tests.title') }}</a>@endallowed</p>@endif
    <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">@foreach ($tests as $t) @php $id = (string) $t->id; @endphp
        <li class="card !p-4 text-sm"><p class="flex items-start justify-between gap-2"><span class="min-w-0 break-words font-semibold">{{ $t->name }}</span>@if ($may)<a href="{{ route('panel.diag_reagents.tests.edit', $t) }}" class="btn-link !px-0 !py-0">{{ __('diag_reagents.write') }}</a>@endif</p>
            @forelse ($supplies[$id] ?? [] as $s)<p class="mt-1 flex justify-between gap-2 text-gray-700"><span class="min-w-0">{{ $s->item->name }}</span><span class="shrink-0">{{ Display::quantity($s->qty) }} {{ $en ? $s->unit->name_en : $s->unit->name_bn }}</span></p>@empty<p class="mt-1 text-gray-500">{{ __('diag_reagents.nothing_written') }}</p>@endforelse
            @isset($left[$id])<p @class(['mt-2 border-t border-gray-100 pt-2', 'text-amber-800' => $left[$id]['left'] === 0])>{{ __('diag_reagents.good_for', ['n' => Display::number($left[$id]['left'])]) }}<span class="block text-xs text-gray-600">{{ __('diag_reagents.first_out', ['item' => $left[$id]['item']]) }}</span></p>@endisset</li>@endforeach</ul>
</x-layouts.panel>
