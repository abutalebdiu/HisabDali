{{-- M43.03 The board (/panel/laundry_work): late, today, tomorrow, later, ready. Needs what LaundryWorkController::index gives. Added by hand (batch 27). --}}
@php
    use App\Modules\LaundryWork\Support\WorkSteps; use App\Support\Access\Access; use App\Support\Display;
    $none = collect($groups)->sum('count') === 0;
@endphp
<x-layouts.panel :title="__('laundry_work.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_work.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('laundry_work.intro') }}</p>
    @include('laundry_work::partials.nav', ['at' => 'board'])
    @foreach (['work', 'pieces'] as $field)@error($field)<div class="alert-error mb-4" role="alert">{{ $message }}</div>@enderror @endforeach

    @if ($only === null && $may && ! $none)
        <form method="POST" action="{{ route('panel.laundry_work.scanned') }}" class="card mb-4 flex flex-wrap items-end gap-2">
            @csrf
            <div class="grow sm:grow-0"><label for="quick_tag" class="label">{{ __('laundry_work.fields.tag') }}</label><input type="text" id="quick_tag" name="tag" class="input" maxlength="40" autocomplete="off" inputmode="text" placeholder="{{ __('laundry_work.scan.example') }}"></div>
            <div><label for="quick_step" class="label">{{ __('laundry_work.fields.step') }}</label><select id="quick_step" name="step" class="input">@foreach ([...$steps, WorkSteps::READY] as $step)<option value="{{ $step }}">{{ __('laundry_work.press.'.$step) }}</option>@endforeach</select></div>
            <button type="submit" class="btn-secondary">{{ __('laundry_work.scan.button') }}</button>
        </form>
    @endif

    @if ($uncollected > 0)<p class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="note">{{ __('laundry_work.uncollected.short', ['count' => Display::number($uncollected), 'days' => Display::number($days)]) }} <a href="{{ route('panel.laundry_work.uncollected') }}" class="btn-link">{{ __('laundry_work.look') }}</a></p>@endif

    @if ($none)
        <div class="card text-gray-600"><p>{{ __($only === null ? 'laundry_work.empty' : 'laundry_work.empty_part') }}</p>@if (Access::allows('service.laundry.order.create') && Route::has('panel.laundry_orders.create'))<p class="mt-2"><a href="{{ route('panel.laundry_orders.create') }}" class="btn-primary">{{ __('laundry_work.new_order') }}</a></p>@endif</div>
    @endif

    @foreach ($groups as $key => $group)
        @continue ($group['count'] === 0)
        <details class="mb-4" id="part-{{ $key }}" @if ($key !== 'later' || $only !== null) open @endif>
            <summary @class(['mb-1 cursor-pointer font-semibold', 'text-rose-700' => $key === 'late'])>{{ __('laundry_work.groups.'.$key) }} ({{ Display::number($group['count']) }})</summary>
            <ul class="card divide-y divide-gray-100 !p-0">@foreach ($group['orders'] as $order)@include('laundry_work::partials.card', ['order' => $order])@endforeach</ul>
            @if ($group['count'] > $group['orders']->count())<p class="mt-1 text-sm"><a href="{{ route('panel.laundry_work.index', ['group' => $key]) }}" class="btn-link">{{ __('laundry_work.all_of_part', ['count' => Display::number($group['count'])]) }}</a></p>@endif
        </details>
    @endforeach
    @if ($only !== null)<p><a href="{{ route('panel.laundry_work.index') }}" class="btn-link !px-0">← {{ __('laundry_work.back_to_board') }}</a></p>@endif

    @if ($marked->isNotEmpty())
        <section class="mb-4" aria-labelledby="marked">
            <h2 id="marked" class="font-semibold">{{ __('laundry_work.marked.title') }} ({{ Display::number($marked->count()) }})</h2>
            <p class="mb-1 text-sm text-gray-600">{{ __('laundry_work.marked.help') }}</p>
            <ul class="card divide-y divide-gray-100 !p-0">
                @foreach ($marked as $piece)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 sm:px-4"><a href="{{ route('panel.laundry_work.show', $piece->order_id) }}" class="hover:underline"><span class="font-medium">{{ $piece->tagText() }}</span> {{ $piece->garment?->label() ?? $piece->line?->label() }} <span class="text-sm text-gray-600">{{ $piece->order->customer_name }}</span></a><span class="rounded-full bg-amber-100 px-2 text-xs font-medium text-amber-900">{{ WorkSteps::where($piece) }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.panel>
