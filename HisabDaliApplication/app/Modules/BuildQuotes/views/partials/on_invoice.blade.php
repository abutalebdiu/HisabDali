{{-- M64.05 On the common "make a bill" page: the site the bill goes to, and a word when its limit is passed knowingly. Needs $quotation. Added by hand (batch 39). --}}
@php $itsSite = \App\Modules\BuildQuotes\Support\Quotes::of((string) $quotation->id)?->site; @endphp
@if ($itsSite !== null && (string) $itsSite->party_id === (string) $quotation->party_id)
    <section class="card space-y-2"><p class="text-sm">{{ __('build_quotes.on_site', ['name' => $itsSite->name]) }}</p>
        @error('site_id')<p class="error">{{ $message }}</p>@enderror
        @if ($errors->has('over') || old('site_over'))@error('over')<p class="error">{{ $message }}</p>@enderror @allowed('commerce.hardware.site.manage')<x-form.text name="site_over" :label="__('site_credits.sale.over')" maxlength="200" />@endallowed @endif</section>
@endif
