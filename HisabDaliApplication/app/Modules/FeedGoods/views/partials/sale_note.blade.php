{{-- M60.01 At a sale of a feed shop: one plain line that a vet has to be asked. No need of anything; empty for every other business. Added by hand (batch 36). --}}
@if (\App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'commerce.feed_shop') && \App\Modules\FeedGoods\Support\Goods::hasMedicine((string) \App\Support\Access\CurrentBusiness::id()))
    <p class="mb-3 rounded-xl bg-sky-50 px-3 py-2 text-sm text-sky-900 print:hidden" role="note">{{ \App\Modules\FeedGoods\Support\ClinicWords::say('feed_goods.vet') }}</p>
@endif
