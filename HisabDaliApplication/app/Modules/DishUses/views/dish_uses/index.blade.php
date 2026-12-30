{{-- M82.03 Raw material that waits, dishes without a recipe, the switch. Needs $on, $waits, $without, $mayPress, $mayManage. Added by hand (batch 46). --}}
@php use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display; $b = CurrentBusiness::get(); $any = $waits->contains(fn ($r) => $r->held > 0 || $r->why === 'recipe'); @endphp
<x-layouts.panel :title="__('dish_uses.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('dish_uses.title') }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('dish_uses.intro') }}</p>
    @include('rest_menu::partials.nav', ['at' => 'uses'])
    @if (! $on)<p class="card mb-4 max-w-3xl text-sm text-amber-800" role="status">{{ __('dish_uses.setting.off_now') }}</p>@endif

    <section class="mb-5 max-w-3xl">
        <h2 class="mb-2 font-semibold">{{ __('dish_uses.waits.title') }}</h2>
        @if ($waits->isEmpty())<p class="card text-sm text-gray-600">{{ __('dish_uses.waits.none') }}</p>
        @else
            <p class="help mb-2 !mt-0">{{ __('dish_uses.waits.help') }}</p>
            <ul class="card divide-y divide-gray-100 !p-0">
                @foreach ($waits as $r)
                    <li class="px-4 py-3">
                        <div class="flex items-start justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ $r->item->name }}</span><span class="block text-sm text-gray-600">{{ __('dish_uses.waits.sales', ['n' => Display::number($r->sales), 'day' => Display::date(\Carbon\CarbonImmutable::parse($r->since))]) }}</span><span class="block text-sm text-gray-600">{{ __('dish_uses.why.'.$r->why) }}</span></span>
                            <span class="shrink-0 text-right"><span class="font-semibold">{{ StockQty::text($r->item, $r->qty, $b) }}</span>@if ($r->why !== 'recipe')<span class="block text-sm text-gray-600">{{ __('dish_uses.waits.have', ['qty' => StockQty::text($r->item, Num::format($r->held, 3), $b)]) }}</span>@endif</span></div>
                        @if ($mayPress)<div class="mt-1 flex flex-wrap gap-x-4 text-sm">
                            @if ($r->held > 0 || $r->why === 'recipe')<form method="POST" action="{{ route('panel.dish_uses.cut') }}">@csrf<input type="hidden" name="item_id" value="{{ $r->item->getKey() }}"><button type="submit" class="btn-link min-h-11 !px-0">{{ __('dish_uses.cut.button') }}</button></form>@endif
                            <form method="POST" action="{{ route('panel.dish_uses.leave') }}">@csrf<input type="hidden" name="item_id" value="{{ $r->item->getKey() }}"><button type="submit" class="btn-link min-h-11 !px-0 text-gray-600">{{ __('dish_uses.leave') }}</button></form>
                        </div>@endif
                    </li>
                @endforeach
            </ul>
            @if ($mayPress)<div class="mt-3 flex flex-wrap gap-2">@if ($any)<form method="POST" action="{{ route('panel.dish_uses.cut') }}">@csrf<button type="submit" class="btn-primary">{{ __('dish_uses.cut.button_all') }}</button></form>@endif
                @if (Route::has('panel.rest_market.create') && Access::allows('service.restaurant.market.record'))<a class="btn-secondary" href="{{ route('panel.rest_market.create') }}">{{ __('dish_uses.market') }}</a>@endif</div>
                <p class="help">{{ __('dish_uses.leave_help') }}</p>@endif
        @endif
    </section>

    <section class="mb-5 max-w-3xl">
        <h2 class="mb-2 font-semibold">{{ __('dish_uses.without.title') }}</h2>
        @if ($without->isEmpty())<p class="card text-sm text-gray-600">{{ __('dish_uses.without.none') }}</p>
        @else
            <p class="help mb-2 !mt-0">{{ __('dish_uses.without.help', ['n' => Display::number($without->count())]) }}</p>
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($without as $r)<li class="flex items-center justify-between gap-3 px-4 py-2"><span class="min-w-0"><span class="font-medium">{{ $r['size']->dish->title() }}</span><span class="block text-gray-600">{{ __('dish_uses.without.sold', ['n' => Display::quantity(Num::format($r['plates'], 3))]) }}</span></span>@if ($mayManage)<a class="btn-secondary shrink-0" href="{{ route('panel.rest_recipes.edit', $r['size']->dish_id) }}">{{ __('rest_recipes.write') }}</a>@endif</li>@endforeach</ul>
        @endif
    </section>

    <section class="card max-w-3xl"><h2 class="font-semibold">{{ __('dish_uses.setting.title') }}</h2>
        <p class="help">{{ __($on ? 'dish_uses.setting.on_help' : 'dish_uses.setting.off_help') }} {{ __('dish_uses.returns') }}</p>
        @if ($mayManage)<form method="POST" action="{{ route('panel.dish_uses.setting') }}" class="mt-2">@csrf<input type="hidden" name="cut" value="{{ $on ? 0 : 1 }}"><button type="submit" class="btn-secondary">{{ __($on ? 'dish_uses.setting.turn_off' : 'dish_uses.setting.turn_on') }}</button></form>@endif
    </section>
</x-layouts.panel>
