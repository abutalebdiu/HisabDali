{{-- M64 On the page of a sale of such a shop: its site or a way to say it, and the delivery to the site. Needs $sale. Added by hand (batch 38). --}}
@php
    use App\Modules\SiteCredits\Support\Sites; use App\Modules\SiteCredits\Support\SiteSales; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness;
    $itsSite = SiteSales::siteOf((string) $sale->id); $mayTie = $itsSite === null && $sale->isPosted() && Access::allows('commerce.hardware.site.manage'); $toChoose = $mayTie ? Sites::options(CurrentBusiness::get(), (string) $sale->party_id) : [];
@endphp
@if ($itsSite !== null || $toChoose !== [])
    <section class="card space-y-2 text-sm print:hidden">
        @if ($itsSite !== null)
            <p><a href="{{ route('panel.site_credits.show', $itsSite->id) }}" class="btn-link !px-0">{{ __('site_credits.sale.on', ['name' => $itsSite->name]) }}</a></p>
            @if ($sale->isPosted())@allowed('commerce.hardware.delivery.manage')<a href="{{ route('panel.site_deliveries.create', ['sale' => $sale->id]) }}" class="btn-secondary w-full justify-center">{{ __('site_credits.buttons.delivery') }}</a>@endallowed @endif
        @else
            <form method="POST" action="{{ route('panel.site_credits.tie') }}" class="space-y-2">@csrf<input type="hidden" name="sales[]" value="{{ $sale->id }}">
                <x-form.select name="site_id" :label="__('site_credits.sale.tie')" :options="$toChoose" /><button type="submit" class="btn-secondary w-full justify-center">{{ __('site_credits.sale.tie_save') }}</button></form>
        @endif
    </section>
@endif
