{{--
    PG-P27 বিজ্ঞাপন দিন (/ads/post), the first page: what it is, the category
    if the poster knows it, and drafts to go on with. Needs $options,
    $selected, $drafts. Added by hand (batch 19).
--}}
@php use App\Support\Display; $chosen = old('category', $selected); @endphp
<x-layouts.market :title="__('classifieds.post.title')" active="ads" :sample="false">
    <div class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">{{ __('classifieds.post.title') }}</h1>
        <p class="mt-1 text-gray-600">{{ __('classifieds.post.intro') }} {{ __('classifieds.post.one_thing') }}</p>

        @include('ad_writer::partials.start')
        <form method="POST" action="{{ route('ads.store') }}" class="mt-6 space-y-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" novalidate>
            @csrf
            <x-form.text name="title" :label="__('classifieds.fields.title')" :value="$title ?? null" required minlength="10" maxlength="70" class="h-12" :help="__('classifieds.help.title')" />
            <div>
                <label for="category" class="label">{{ __('classifieds.fields.category') }}</label>
                <select id="category" name="category" @class(['input h-12', 'input-error' => $errors->has('category')])>
                    <option value="">{{ __('classifieds.post.choose') }}</option>
                    @foreach ($options as $group => $list)
                        <optgroup label="{{ $group }}">
                            @foreach ($list as $id => $name)<option value="{{ $id }}" @selected($chosen === $id)>{{ $name }}</option>@endforeach
                        </optgroup>
                    @endforeach
                </select>
                <p class="help">{{ __('classifieds.help.category') }}</p>
                @error('category')<p class="error">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn-primary h-12 w-full justify-center text-base sm:w-auto sm:px-10">{{ __('classifieds.post.begin') }}</button>
            <p class="text-sm"><a href="{{ route('ads.rules') }}" class="font-medium text-emerald-700 hover:underline">{{ __('classifieds.rules.read') }}</a></p>
        </form>

        @if ($drafts->isNotEmpty())
            <section class="mt-6 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="font-semibold text-gray-900">{{ __('classifieds.post.drafts') }}</h2>
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($drafts as $draft)
                        <li class="flex flex-wrap items-center gap-3 py-3 text-sm">
                            <span class="min-w-0 flex-1"><span class="block break-words font-medium text-gray-900">{{ $draft->shownTitle() }}</span>
                                <span class="text-gray-500">{{ $draft->category?->label() ?? __('classifieds.post.untitled_category') }} · {{ __('market.ads.photos', ['count' => Display::number($draft->photos->count())]) }} · {{ __('classifieds.mine.touched_on', ['date' => Display::date($draft->touched_at->copy()->timezone('Asia/Dhaka'))]) }}</span></span>
                            <a href="{{ route('ads.edit', $draft) }}" class="btn-secondary h-10">{{ __('classifieds.post.go_on') }}</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-layouts.market>
