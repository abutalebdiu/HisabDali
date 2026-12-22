{{-- M15.12 One online product for the admin: what buyers read, what the rules say, the decision (/admin/online-products/{id}). Added by hand (batch 12). --}}
@php use App\Support\Display; @endphp
<x-layouts.admin :title="$listing->title()">
    <a href="{{ route('admin.listing_review.index', ['status' => $listing->status]) }}" class="btn-link !px-0 !text-indigo-700">← {{ __('online_listings.review.title') }}</a>
    <div class="mt-2 mb-4 flex flex-wrap items-center gap-3">
        <h1 class="text-xl font-semibold">{{ $listing->title() }}</h1>
        @include('listings::online_listings._status', ['listing' => $listing])
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="lg:col-span-2">
            @if ($listing->photos->isNotEmpty())
                <ul class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach ($listing->photos as $photo)
                        <li><a href="{{ route('admin.listing_review.photo', [$listing->id, $photo->id, 'large']) }}" target="_blank" rel="noopener"><img src="{{ route('admin.listing_review.photo', [$listing->id, $photo->id, 'small']) }}" alt="{{ __('online_listings.photos.alt', ['name' => $listing->title(), 'n' => Display::number($loop->iteration)]) }}" class="aspect-square w-full rounded-lg object-cover bg-gray-100"></a></li>
                    @endforeach
                </ul>
            @endif
            @include('listings::online_listings._details')
        </div>

        <aside class="space-y-4">
            <section class="card text-sm">
                <h2 class="font-semibold mb-2">{{ __('online_listings.review.seller') }}</h2>
                <p>
                    @if ($profile)<a href="{{ route('admin.sellers.show', $profile) }}" class="text-indigo-700 hover:underline">{{ $listing->business->name }}</a> ({{ $profile->statusLabel() }})
                    @else{{ $listing->business->name }} ({{ __('online_listings.review.not_verified') }})@endif
                </p>
                <p class="text-gray-600">{{ $listing->business->owner?->name }}</p>
                <p class="text-gray-600">{{ __('online_listings.review.count') }}: {{ Display::number($liveCount) }}</p>
            </section>
            <section class="card text-sm">
                <h2 class="font-semibold mb-2">{{ __('online_listings.review.rules') }}</h2>
                @forelse ($verdict->messages() as $message)
                    <p @class(['mb-1', 'text-red-800' => $verdict->isBlocked(), 'text-amber-800' => ! $verdict->isBlocked()])>{{ $message }}</p>
                @empty
                    <p class="text-emerald-700">{{ __('online_listings.review.rules_ok') }}</p>
                @endforelse
                @if ($missing !== [])
                    <p class="mt-2 text-amber-800">{{ __('online_listings.review.not_ready') }}: {{ implode(', ', $missing) }}</p>
                @endif
            </section>
            @if ($decisions !== [])
                @allowed('admin.listing.approve')
                <section class="card">
                    <h2 class="font-semibold">{{ __('sellers.review.title') }}</h2>
                    <form method="POST" action="{{ route('admin.listing_review.decide', $listing->id) }}" class="mt-3 space-y-4" novalidate>
                        @csrf
                        @method('PATCH')
                        <fieldset>
                            <legend class="label">{{ __('sellers.review.decision') }}</legend>
                            <div class="space-y-2">
                                @foreach ($decisions as $decision)
                                    <label class="flex items-start gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm hover:bg-gray-50">
                                        <input type="radio" name="decision" value="{{ $decision }}" @checked(old('decision') === $decision) class="mt-0.5 h-4 w-4 border-gray-300 text-indigo-600">
                                        <span>{{ __('online_listings.review.decisions.'.$decision) }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @error('decision')<p class="error">{{ $message }}</p>@enderror
                        </fieldset>
                        <x-form.textarea name="reason" :label="__('sellers.review.reason')" :help="__('sellers.review.reason_help')" maxlength="500" required />
                        <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('sellers.review.save') }}</button>
                    </form>
                </section>
                @endallowed
            @endif
            <section class="card">
                <h2 class="mb-3 font-semibold">{{ __('sellers.history.title') }}</h2>
                @include('sellers::partials.history', ['history' => $history, 'forAdmin' => true])
            </section>
        </aside>
    </div>
</x-layouts.admin>
