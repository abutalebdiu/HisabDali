{{-- M71.02, M71.04 One entry of the workshop: what went in, what came out, who worked on it, once more, taking it back. Needs $make, $f (MakeFigures::of), $money, $mayWrite, $mayManage, $formKey, $voucher. Added by hand (batch 42). --}}
@php use App\Modules\FurnitureMakes\Support\MakeFigures; use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Support\Access\Access; use App\Support\Display; $q = fn ($v) => Display::quantity(is_int($v) ? Num::format($v, 3) : $v); $done = $make->isDone(); @endphp
<x-layouts.panel :title="__('furniture_makes.kinds.'.$make->kind)">
    <a href="{{ route('panel.furniture_makes.index') }}" class="btn-link !px-0">← {{ __('furniture_makes.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('furniture_makes.kinds.'.$make->kind) }}@if ($make->item): {{ $make->item->name }}@endif</h1>
    <p class="mb-3 text-sm text-gray-600">{{ Display::date($make->day) }}@if ($make->creator) · {{ __('furniture_makes.by', ['name' => $make->creator->name]) }}@endif @if ($make->operation) · @if (Route::has('panel.furniture_orders.show') && Access::allows('commerce.furniture.order.view'))<a class="underline" href="{{ route('panel.furniture_orders.show', $make->operation_id) }}">{{ Display::digits((string) $make->operation->code) }}</a>@else{{ Display::digits((string) $make->operation->code) }}@endif @endif</p>
    @if (! $done)<p class="card mb-4 max-w-3xl border-amber-300 bg-amber-50" role="status">{{ __('furniture_makes.undone_why', ['reason' => $make->undo_reason]) }}</p>@endif

    @foreach (['out', 'in', 'left'] as $side)
        @continue ($f[$side] === [])
        <section class="card mb-4 max-w-3xl !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('furniture_makes.sides.'.$side) }}</h2>
            <ul class="divide-y divide-gray-100">@foreach ($f[$side] as $l)<li class="flex justify-between gap-3 px-4 py-2"><span>{{ $l->name }}</span><span class="shrink-0 text-right"><span class="font-semibold">{{ $q($l->qty) }} {{ MakeFigures::unit($l) }}</span>@if ($money)<span class="block text-sm text-gray-600">{{ Money::show((int) $l->paisa) }}@if ($side === 'in' && (float) $l->qty > 0) ({{ __('furniture_makes.each', ['price' => Money::show(Num::mulDiv((int) $l->paisa, 1000, Num::parse((string) $l->qty, 3))), 'unit' => MakeFigures::unit($l)]) }})@endif</span>@endif</span></li>@endforeach
                @if ($money && $side === 'out')<li class="flex justify-between gap-3 px-4 py-2 font-semibold"><span>{{ __('furniture_makes.all') }}</span><span>{{ Money::show($f['paisa']) }}</span></li>@endif</ul></section>
    @endforeach
    @if ($f['percent'] !== null)<p class="card mb-4 max-w-3xl">{{ __('furniture_makes.percent', ['in' => $q($f['wood_in']), 'out' => $q($f['wood_out']), 'percent' => $q($f['percent'])]) }}</p>@endif
    @if ($make->words)<p class="mb-3 max-w-3xl">{{ $make->words }}</p>@endif
    @if ($money && $make->kind !== 'use')<p class="help mb-4 max-w-3xl">{{ __('furniture_makes.worth_help') }}</p>@endif

    @includeWhen($done && $make->kind === 'show', 'furniture_makes::partials.workers')

    <div class="mt-4 flex flex-wrap items-center gap-3">
        @if ($mayWrite && $make->kind === 'show')<form method="POST" action="{{ route('panel.furniture_makes.again', $make) }}">@csrf<input type="hidden" name="form_key" value="{{ $formKey }}"><button type="submit" class="btn-primary">{{ __('furniture_makes.again') }}</button></form>@endif
        @if ($mayWrite && $make->kind !== 'use')<a class="btn-secondary" href="{{ route('panel.furniture_makes.create', ['kind' => $make->kind, 'from' => $make->getKey()]) }}">{{ __('furniture_makes.like') }}</a>@endif
        @if ($voucher)<a class="underline" href="{{ route('panel.vouchers.show', $make->voucher_id) }}">{{ __('furniture_makes.books') }}</a>@endif
    </div>
    @if ($mayWrite && $make->kind === 'show')<p class="help mt-1 max-w-3xl">{{ __('furniture_makes.again_help') }}</p>@endif

    @if ($done && $mayManage)
        <details class="card mt-6 max-w-3xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-red-700">{{ __('furniture_makes.undo') }}</summary>
            <p class="help mt-2">{{ __('furniture_makes.undo_help.'.($make->kind === 'use' ? 'use' : 'run')) }}</p>
            <form method="POST" action="{{ route('panel.furniture_makes.undo', $make) }}" class="mt-2 space-y-3">@csrf<x-form.text name="reason" :label="__('furniture_makes.fields.reason')" maxlength="200" required /><button type="submit" class="btn-danger">{{ __('furniture_makes.undo') }}</button></form></details>
    @endif
</x-layouts.panel>
