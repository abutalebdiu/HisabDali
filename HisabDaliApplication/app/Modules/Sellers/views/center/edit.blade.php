{{--
    M15.01 The seller's details and papers (/panel/seller/edit). Added by
    hand (batch 10). Which papers are needed follows the kind of seller;
    saved numbers show masked and an empty box keeps them.
--}}
@php
    use App\Modules\Sellers\Models\SellerPaper;
    use App\Modules\Sellers\Support\SellerSettings;
    use App\Support\Display;

    $saved = $profile->exists;
    $kind = old('seller_kind', $profile->seller_kind);
    $needs = collect($kinds)->map(fn ($k) => $k['papers'] ?? [])->all();
    $maxMb = Display::number((string) round(SellerSettings::get('paper_max_kb') / 1024));
@endphp

<x-layouts.panel :title="__('sellers.center.title')">
    <a href="{{ route('panel.seller.show') }}" class="btn-link !px-0">← {{ __('sellers.center.title') }}</a>
    <h1 class="mt-2 mb-4 text-xl sm:text-2xl font-semibold">{{ __('sellers.center.form_title') }}</h1>

    @if ($profile->isApproved())
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('sellers.center.recheck_note') }}</p>
    @endif

    <form method="POST" action="{{ route('panel.seller.update') }}" enctype="multipart/form-data" class="space-y-4" novalidate>
        @csrf
        @method('PUT')

        <section class="card">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="seller_kind" :label="__('sellers.fields.seller_kind')" :value="$profile->seller_kind" :options="__('sellers.options.seller_kind')" :help="__('sellers.help.seller_kind')" required />
                <x-form.text name="full_name" :label="__('sellers.fields.full_name')" :value="$profile->full_name" :help="__('sellers.help.full_name')" maxlength="100" required />
                <x-form.text name="nid" :label="__('sellers.fields.nid')" inputmode="numeric" maxlength="25" autocomplete="off"
                             :help="$saved && $profile->nid ? __('sellers.help.keep', ['value' => Display::digits((string) $profile->maskedSensitive('nid'))]) : __('sellers.help.nid')" />
                <x-form.mobile name="mobile" :label="__('sellers.fields.mobile')"
                               :help="$saved && $profile->mobile ? __('sellers.help.keep', ['value' => Display::digits((string) $profile->maskedSensitive('mobile'))]) : __('sellers.help.mobile')" />
                <x-form.textarea name="address" :label="__('sellers.fields.address')" :value="$profile->address" :help="__('sellers.help.address')" maxlength="300" required />
            </div>
        </section>

        <section class="card">
            <h2 class="font-semibold">{{ __('sellers.center.papers') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('sellers.center.papers_help', ['max' => $maxMb]) }}</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach (SellerPaper::KINDS as $paper)
                    @php $need = in_array($paper, $needs[$kind] ?? [], true); @endphp
                    <div data-paper="{{ $paper }}">
                        <label for="paper_{{ $paper }}" class="label">
                            {{ __('sellers.papers.'.$paper) }}
                            <span class="text-red-600" data-needed @if (! $need) hidden @endif title="{{ __('ui.required_mark') }}">*</span>
                        </label>
                        <input id="paper_{{ $paper }}" type="file" name="papers[{{ $paper }}]"
                               accept="{{ $paper === 'photo' ? 'image/jpeg,image/png,image/webp' : 'image/jpeg,image/png,image/webp,application/pdf' }}"
                               @class(['input file:mr-3 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-3 file:py-1.5 file:text-emerald-700', 'input-error' => $errors->has('papers.'.$paper)])>
                        @if ($papers->has($paper))
                            <p class="help">✓ {{ __('sellers.center.given') }} <a href="{{ route('panel.seller.paper', $papers[$paper]) }}" target="_blank" rel="noopener" class="btn-link">{{ __('ui.view') }}</a></p>
                        @endif
                        @error('papers.'.$paper)<p class="error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
            <p class="help mt-4">{{ __('sellers.center.private') }}</p>
        </section>

        <div class="flex flex-wrap gap-2">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.seller.show') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
        <p class="text-sm text-gray-500">{{ __('sellers.center.save_note') }}</p>
    </form>

    <script>
        // The star beside each paper follows the chosen kind of seller; the server checks again when it is sent.
        (() => {
            const needs = @js($needs);
            const kind = document.getElementById('seller_kind');
            const mark = () => document.querySelectorAll('[data-paper]').forEach((box) => {
                box.querySelector('[data-needed]').hidden = !(needs[kind.value] ?? []).includes(box.dataset.paper);
            });
            kind?.addEventListener('change', mark);
        })();
    </script>
</x-layouts.panel>
