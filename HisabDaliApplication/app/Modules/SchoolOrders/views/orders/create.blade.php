{{-- M66.03 First step of an order: which school, how many pupils of each class. A plain GET, so it works without javascript. Needs $schools, $school, $lists, $pupils, $year. Written by hand (batch 39). --}}
@php use App\Support\Display; $now = $lists->filter(fn ($l) => $l->year >= $year); $old = $lists->filter(fn ($l) => $l->year < $year); @endphp
<x-layouts.panel :title="__('school_orders.order.add')">
    <a href="{{ route('panel.school_orders.index') }}" class="btn-link !px-0">← {{ __('school_orders.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('school_orders.order.add') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __('school_orders.order.step1') }}</p>
    <form method="GET" action="{{ route('panel.school_orders.create') }}" class="card mb-4 flex max-w-2xl flex-wrap items-end gap-2">
        <div class="min-w-56 flex-1"><label for="school" class="label">{{ __('school_orders.fields.school_id') }}</label><select id="school" name="school" class="input" onchange="this.form.submit()"><option value="">{{ __('school_orders.order.pick') }}</option>@foreach ($schools as $id => $name)<option value="{{ $id }}" @selected((string) $school?->id === (string) $id)>{{ $name }}</option>@endforeach</select></div>
        <button type="submit" class="btn-secondary">{{ __('school_orders.show') }}</button>
    </form>
    @if ($school)
        <form method="GET" action="{{ route('panel.school_orders.create') }}" class="max-w-2xl space-y-4">
            <input type="hidden" name="school" value="{{ $school->id }}"><input type="hidden" name="step" value="2">
            @if ($lists->isEmpty())<p class="card text-gray-600">{{ __('school_orders.order.no_lists') }} <a href="{{ route('panel.book_lists.create', ['school' => $school->id]) }}" class="text-emerald-700 underline">{{ __('school_orders.lists.add') }}</a></p>@else
                <section class="card space-y-3"><p class="text-sm text-gray-600">{{ __('school_orders.help.pupils_only') }}</p>
                    @foreach ($now as $list)<div class="grid grid-cols-3 items-center gap-3"><label for="pupils_{{ $list->id }}" class="col-span-2">{{ $list->nameWithYear() }}<span class="block text-xs text-gray-600">{{ __('school_orders.lists.goods_n', ['n' => Display::number($list->lines_count)]) }}</span></label><input type="text" inputmode="numeric" id="pupils_{{ $list->id }}" name="pupils[{{ $list->id }}]" value="{{ isset($pupils[$list->id]) ? Display::number($pupils[$list->id]) : '' }}" class="input" autocomplete="off" aria-label="{{ $list->nameWithYear() }}: {{ __('school_orders.fields.pupils') }}"></div>@endforeach
                    @if ($old->isNotEmpty())<details @if ($now->isEmpty()) open @endif><summary class="cursor-pointer text-emerald-700">{{ implode(', ', $old->pluck('year')->unique()->map(fn ($y) => Display::digits((string) $y))->all()) }}</summary><div class="mt-2 space-y-3">@foreach ($old as $list)<div class="grid grid-cols-3 items-center gap-3"><label for="pupils_{{ $list->id }}" class="col-span-2">{{ $list->nameWithYear() }}</label><input type="text" inputmode="numeric" id="pupils_{{ $list->id }}" name="pupils[{{ $list->id }}]" value="{{ isset($pupils[$list->id]) ? Display::number($pupils[$list->id]) : '' }}" class="input" autocomplete="off"></div>@endforeach</div></details>@endif
                </section>
            @endif
            <button type="submit" class="btn-primary">{{ __('school_orders.order.next') }}</button>
        </form>
    @endif
</x-layouts.panel>
