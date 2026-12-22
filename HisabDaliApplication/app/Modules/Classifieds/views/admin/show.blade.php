{{-- M80.02 One ad for the admin: as it will be seen, whose it is, where its pictures stand too, and taking it down. Needs $ad, $photos, $elsewhere, $others, $kind. Added by hand (batch 19). --}}
@php use App\Modules\Classifieds\Models\Ad; use App\Support\Display; $url = fn ($photo, $size) => route('admin.ads.photo', [$ad, $photo, $size]); $day = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')); @endphp
<x-layouts.admin :title="$ad->number">
    <a href="{{ route('admin.ads.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('classifieds.admin.title') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold"><span class="font-mono">{{ $ad->number }}</span> @include('classifieds::partials.state')</h1>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            @include('classifieds::partials.ad')
            <section class="card">
                <h2 class="font-semibold">{{ __('classifieds.fields.photos') }}</h2>
                <p class="help">{{ __('classifieds.admin.photo_warning') }}</p>
                <ul class="mt-3 space-y-3">
                    @foreach ($photos as $i => $photo)
                        <li class="flex gap-3 text-sm">
                            <a href="{{ $url($photo, 'big') }}" class="shrink-0"><img src="{{ $url($photo, 'small') }}" alt="{{ __('classifieds.post.photo_n', ['n' => Display::number($i + 1)]) }}" loading="lazy" class="h-20 w-28 rounded border border-gray-200 object-cover"></a>
                            <span class="min-w-0">
                                @foreach ((array) $photo->warnings as $warning)<span class="block text-amber-800">{{ __('classifieds.photo.warnings.'.$warning) }}</span>@endforeach
                                @foreach ($elsewhere->get((string) $photo->getKey(), []) as $there)
                                    <span class="block text-red-700">{{ __('classifieds.admin.'.($there['exact'] ? 'photo_same' : 'photo_like')) }} <a href="{{ route('admin.ads.show', $there['ad']) }}" class="font-mono text-indigo-700 hover:underline">{{ $there['ad']->number }}</a></span>
                                @endforeach
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
        <div class="space-y-4">
            <section class="card space-y-1 text-sm">
                <h2 class="font-semibold">{{ __('classifieds.admin.poster') }}</h2>
                <p>@allowed('admin.user.view')<a href="{{ route('admin.users.show', $ad->user_id) }}" class="text-indigo-700 hover:underline">{{ $ad->user?->name }}</a>@else{{ $ad->user?->name }}@endallowed</p>
                <p class="text-gray-600">{{ $ad->business ? __('classifieds.admin.of_business', ['name' => $ad->business->name]) : __('classifieds.admin.person') }}</p>
                <p class="text-gray-600">{{ __('classifieds.admin.contact') }}: {{ $ad->contact_name }}, {{ __('classifieds.contact.'.$ad->contact_mode) }} {{ $ad->contact_mobile ? $ad->maskedMobile() : '' }}@if ($ad->whatsapp) · {{ __('classifieds.admin.whatsapp') }}@endif</p>
                <p class="text-gray-600">{{ __('ad_categories.options.kind.'.$kind) }} · {{ __('classifieds.mine.sent_on', ['date' => $day($ad->submitted_at)]) }}</p>
                @if ($ad->rules_agreed_at)<p class="text-gray-600">{{ __('classifieds.admin.agreed', ['version' => Display::number($ad->rules_version), 'date' => $day($ad->rules_agreed_at)]) }}</p>@endif
                @if ($ad->check_word)<p class="text-amber-800">{{ __('classifieds.admin.word', ['word' => $ad->check_word]) }}</p>@endif
                @if ($ad->admin_reason)<p class="text-red-700">{{ __('classifieds.mine.reason', ['reason' => $ad->admin_reason]) }}</p>@endif
            </section>
            @if ($others->isNotEmpty())
                <section class="card text-sm">
                    <h2 class="font-semibold">{{ __('classifieds.admin.others', ['count' => Display::number($others->count())]) }}</h2>
                    <ul class="mt-2 space-y-1">@foreach ($others as $other)<li class="flex flex-wrap items-center gap-2"><a href="{{ route('admin.ads.show', $other) }}" class="font-mono text-indigo-700 hover:underline">{{ $other->number }}</a> <span class="min-w-0 break-words">{{ $other->title }}</span> @include('classifieds::partials.state', ['ad' => $other])</li>@endforeach</ul>
                </section>
            @endif
            @if ($ad->state !== Ad::REJECTED)
                @allowed('admin.ad.update')
                <form method="POST" action="{{ route('admin.ads.take_down', $ad) }}" class="card space-y-3" novalidate>
                    @csrf
                    <h2 class="font-semibold">{{ __('classifieds.admin.take_down') }}</h2>
                    <x-form.textarea name="reason" :label="__('classifieds.fields.reason')" maxlength="500" required :help="__('classifieds.admin.take_down_help')" />
                    <button type="submit" class="btn-secondary !text-red-700">{{ __('classifieds.admin.take_down') }}</button>
                </form>
                @endallowed
            @endif
        </div>
    </div>
</x-layouts.admin>
