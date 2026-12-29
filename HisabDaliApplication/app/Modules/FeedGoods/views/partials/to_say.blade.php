{{-- M60.01 On a sale that was made: the days written on the packets, for the seller to say. Needs $items (list of item ids). Added by hand (batch 36). --}}
@if (\App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'commerce.feed_shop') && ($say = \App\Modules\FeedGoods\Support\Goods::toSay((string) \App\Support\Access\CurrentBusiness::id(), array_values(array_filter($items)))) !== [])
    <div class="mt-3 rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-900" role="note"><p class="font-medium">{{ \App\Modules\FeedGoods\Support\ClinicWords::say('feed_goods.say') }}</p>@foreach ($say as $name => $words)<p>{{ __('feed_goods.say_line', ['name' => $name, 'words' => $words]) }}</p>@endforeach</div>
@endif
