{{-- M80.15 Keep a search (/account/ad_searches/new): what is looked for, a name, how to hear. Needs $filters, $address (as it goes into the form), $smsOffered, $full, $most. Added by hand (batch 24). --}}
@php use App\Modules\AdSearches\Support\AdSearches; use App\Modules\Classifieds\Support\AdSettings; use App\Support\Display; use Illuminate\Support\Arr; $back = $filters->category ? route('ads.category', [$filters->category->key] + AdSearches::address($filters)) : route('ads.index', AdSearches::address($filters) + ['sort' => 'new']); @endphp
<x-layouts.site :title="__('ad_search.new')">
    @include('site.partials.page-head', ['heading' => __('ad_search.new'), 'intro' => __('ad_search.new_intro'), 'parent' => [__('ad_search.title'), route('account.ad_searches.index')]])
    <section class="mx-auto max-w-2xl space-y-5 px-4 py-8">
        @if ($full)
            <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900"><p>{{ __('ad_search.errors.many', ['max' => Display::number($most)]) }}</p><a href="{{ route('account.ad_searches.index') }}" class="btn-secondary mt-3">{{ __('ad_search.title') }}</a></div>
        @else
            <form method="POST" action="{{ route('account.ad_searches.store') }}" class="space-y-5 rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                @csrf
                @foreach (Arr::dot($address) as $key => $value)
                    @php $parts = explode('.', $key); $field = array_shift($parts).implode('', array_map(fn ($p) => '['.$p.']', $parts)); @endphp
                    <input type="hidden" name="{{ $field }}" value="{{ $value }}">
                @endforeach
                <div>
                    <h2 class="font-semibold text-gray-900">{{ __('ad_search.looks_for') }}</h2>
                    <ul class="mt-2 flex flex-wrap gap-2 text-sm">@foreach (AdSearches::says($filters) as $piece)<li class="break-words rounded-full bg-violet-50 px-3 py-1 text-violet-900">{{ $piece }}</li>@endforeach</ul>
                    <a href="{{ $back }}" class="mt-2 inline-block text-sm font-medium text-violet-700 hover:underline">{{ __('ad_search.change_filters') }}</a>
                </div>
                <x-form.text name="name" :label="__('ad_search.fields.name')" :value="AdSearches::suggest($filters)" maxlength="60" :help="__('ad_search.name_help')" />
                @include('ad_searches::partials.how', ['id' => 'new', 'how' => old('how', 'now'), 'sms' => (bool) old('with_sms')])
                <button type="submit" class="btn-primary h-11 w-full justify-center">{{ __('ad_search.keep') }}</button>
                <p class="text-xs text-gray-500">{{ __('ad_search.ends_help', ['days' => Display::number((int) AdSettings::get('search_days'))]) }} @if (App\Modules\Classifieds\Support\AdVehicles::isOne($filters->category)) {{ __('ad_search.only_people') }}@endif</p>
            </form>
        @endif
    </section>
</x-layouts.site>
