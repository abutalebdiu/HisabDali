{{-- M26.05 The security review before launch (admin). Needs $review, $missing, $passes, $passed, $counts, $door, $past. Added by hand (batch 18). --}}
@php
    use App\Modules\LaunchReview\Support\ShopDoor; use App\Support\Access\Access; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits(Illuminate\Support\Carbon::parse($at)->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : __('launch_review.never');
    $day = fn ($at) => Display::date($at->copy()->timezone('Asia/Dhaka'));
    $write = $review !== null && $review->passed_at === null && Access::allows('admin.launch_review.update');
    $maySign = Access::allows('admin.launch_review.sign');
    $signedByMe = $review !== null && $review->passed_at === null && (string) $review->sign1_by === (string) auth('admin')->id();
@endphp
<x-layouts.admin :title="__('launch_review.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('launch_review.title') }}</h1>
    <p class="mb-4 max-w-3xl text-sm leading-relaxed text-gray-600">{{ __('launch_review.intro') }}</p>
    @include('launch_review::admin._nav', ['active' => 'review'])

    <div class="mb-4 grid gap-4 lg:grid-cols-3">
        <section class="card h-fit text-sm">
            <h2 class="text-base font-semibold">{{ __('launch_review.nav.review') }}</h2>
            @if ($passed)<p @class(['mt-2 font-medium', 'text-emerald-800' => $passes, 'text-red-800' => ! $passes])>{{ __('launch_review.state_long.'.($passes ? 'passed' : 'held'), ['day' => $day($passed->valid_until)]) }}</p>@endif
            @if ($review === null || $review->passed_at === null)<p class="mt-2">{{ __('launch_review.state_long.'.($review ? 'open' : 'none')) }}</p>@endif
            @if ($review)<p class="mt-1 text-gray-600">{{ __('launch_review.last_look', ['time' => $time($review->checked_at)]) }}</p>@endif
            <ul class="mt-3 space-y-1">
                @foreach (App\Modules\LaunchReview\Models\LaunchFinding::SEVERITIES as $s)
                    <li class="flex justify-between"><a class="hover:underline" href="{{ route('admin.launch_review.findings.index', ['severity' => $s]) }}">@include('launch_review::admin._severity', ['severity' => $s])</a><b>{{ Display::number($counts[$s] ?? 0) }}</b></li>
                @endforeach
            </ul>
            @allowed('admin.launch_review.update')
            <div class="mt-4 flex flex-wrap gap-2">
                @if ($review)<form method="POST" action="{{ route('admin.launch_review.check') }}">@csrf<button type="submit" class="btn-secondary">{{ __('launch_review.check') }}</button></form>@endif
                @if ($review === null || $review->passed_at !== null)<form method="POST" action="{{ route('admin.launch_review.start') }}">@csrf<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('launch_review.start') }}</button></form>@endif
            </div>
            <p class="help mt-2">{{ __('launch_review.start_help') }}</p>
            @endallowed
        </section>

        <section class="card h-fit text-sm">
            <h2 class="text-base font-semibold">{{ __('launch_review.sign.title') }}</h2>
            <p class="mt-1 text-gray-600">{{ __('launch_review.sign.help') }}</p>
            @if ($review)
                @foreach (['first' => [$review->firstSigner, $review->sign1_at], 'second' => [$review->secondSigner, $review->sign2_at]] as $key => [$who, $at])
                    <p class="mt-2">{{ __('launch_review.sign.'.$key) }}: @if ($at)<b>{{ $who?->name ?? '—' }}</b>, {{ $time($at) }}@else<span class="text-gray-500">{{ __('launch_review.sign.none') }}</span>@endif</p>
                @endforeach
                @if ($missing !== [])
                    <div class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-amber-900">
                        <p class="font-medium">{{ __('launch_review.missing_title') }}</p>
                        <ul class="list-disc pl-5">@foreach ($missing as [$key, $n])<li>{{ __('launch_review.missing.'.$key, ['count' => Display::number($n)]) }}</li>@endforeach</ul>
                    </div>
                @elseif ($review->passed_at === null && $signedByMe)
                    <p class="mt-3 rounded-lg bg-gray-50 px-3 py-2">{{ __('launch_review.sign.same') }}</p>
                @elseif ($review->passed_at === null && $maySign)
                    <form method="POST" action="{{ route('admin.launch_review.sign') }}" class="mt-2 space-y-3" novalidate>
                        @csrf
                        <x-form.checkbox name="agree" :label="__('launch_review.sign.agree')" />
                        @include('launch_review::admin._code', ['id' => 'sign_code'])
                        <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('launch_review.sign.button') }}</button>
                    </form>
                @endif
            @endif
        </section>

        <section class="card h-fit text-sm">
            <h2 class="text-base font-semibold">{{ __('launch_review.shop.title') }}</h2>
            <p class="mt-2 font-medium">{{ __('launch_review.shop.'.$door['state']) }}</p>
            <p class="text-gray-600">{{ __('launch_review.shop.help.'.$door['state']) }}</p>
            @if ($door['at'])<p class="mt-1 text-xs text-gray-500">{{ __('launch_review.shop.since', ['time' => $time($door['at']), 'name' => $door['name'] ?? '—']) }}</p>@endif
            @if ($door['state'] === ShopDoor::OPEN && ! $passes)<p class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-red-900">{{ __('launch_review.shop.held') }}</p>@endif
            @if ($maySign)
                <details class="mt-3" @if (old('state')) open @endif>
                    <summary class="cursor-pointer text-indigo-700">{{ __('launch_review.shop.change') }}</summary>
                    <form method="POST" action="{{ route('admin.launch_review.shop') }}" class="mt-2 space-y-3" novalidate>
                        @csrf
                        <x-form.select name="state" :label="__('launch_review.fields.state')" :value="$door['state']" :options="['trial' => __('launch_review.shop.trial'), 'closed' => __('launch_review.shop.closed'), 'open' => __('launch_review.shop.open')]" required />
                        <p class="help">{{ __('launch_review.shop.needs') }}</p>
                        <x-form.text name="reason" id="shop_reason" :label="__('launch_review.fields.reason')" maxlength="300" required />
                        @include('launch_review::admin._code', ['id' => 'shop_code'])
                        <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('launch_review.shop.change') }}</button>
                    </form>
                </details>
            @endif
        </section>
    </div>

    @if ($review) @include('launch_review::admin._areas', ['review' => $review, 'write' => $write]) @endif

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <section class="card h-fit text-sm">
            <h2 class="mb-2 text-base font-semibold">{{ __('launch_review.past') }}</h2>
            <ul class="divide-y divide-gray-100">
                @forelse ($past as $r)
                    <li class="flex flex-wrap justify-between gap-2 py-2"><a href="{{ route('admin.launch_review.show', $r->id) }}" class="text-indigo-700 hover:underline">{{ $time($r->created_at) }}</a><span>{{ __('launch_review.state.'.$r->stateKey()) }}</span></li>
                @empty
                    <li class="py-2 text-gray-600">{{ __('launch_review.no_past') }}</li>
                @endforelse
            </ul>
            <div class="mt-3">{{ $past->links() }}</div>
        </section>
        @if ($review && $maySign)
            <details class="card h-fit text-sm">
                <summary class="cursor-pointer font-semibold">{{ __('launch_review.end.title') }}</summary>
                <p class="mt-2 text-gray-600">{{ __('launch_review.end.help') }}</p>
                <form method="POST" action="{{ route('admin.launch_review.end') }}" class="mt-2 space-y-3" novalidate>
                    @csrf
                    <x-form.text name="reason" id="end_reason" :label="__('launch_review.fields.reason')" maxlength="300" required />
                    @include('launch_review::admin._code', ['id' => 'end_code'])
                    <button type="submit" class="btn-secondary">{{ __('launch_review.end.button') }}</button>
                </form>
            </details>
        @endif
    </div>
</x-layouts.admin>
