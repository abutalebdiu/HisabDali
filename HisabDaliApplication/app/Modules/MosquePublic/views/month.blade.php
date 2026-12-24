{{-- M48.06 One month: make its accounts from the books, and every version of it. Needs $ym, $versions, $can, $over, $last, $stale, $may. Added by hand (batch 30). --}}
@php
    use App\Modules\MosquePublic\Support\Months; use App\Support\Display;
    $w = fn (string $key, array $with = []) => __('mosque_public.who.'.$key, $with);
    $at = fn ($time) => Display::date($time?->copy()->timezone('Asia/Dhaka'));
@endphp
<x-layouts.panel :title="Months::label($ym)">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mosque_public.index') }}" class="btn-link !px-0">← {{ __('mosque_public.back') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ Months::label($ym) }}</h1>
    @unless ($over)<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('mosque_public.month_running', ['date' => Months::lastDay($ym)]) }}</p>@endunless
    <div class="grid gap-4 lg:grid-cols-2">
        @if ($may && $can)
            <form method="POST" action="{{ route('panel.mosque_public.store', $ym) }}" class="card space-y-4" novalidate>
                @csrf
                <h2 class="font-semibold">{{ __($versions->isEmpty() ? 'mosque_public.make' : 'mosque_public.make_again') }}</h2>
                <p class="text-sm text-gray-600">{{ __('mosque_public.help.books') }}</p>
                @error('month')<p class="error">{{ $message }}</p>@enderror
                <x-form.checkbox name="show_donors" :label="__('mosque_public.fields.show_donors')" :help="__('mosque_public.help.show_donors')" :checked="$last?->show_donors ?? false" />
                <x-form.checkbox name="show_sums" :label="__('mosque_public.fields.show_sums')" :help="__('mosque_public.help.show_sums')" :checked="$last?->show_sums ?? false" />
                <x-form.textarea name="words" :label="__('mosque_public.fields.words')" :help="__('mosque_public.help.words')" :value="$last?->words" rows="4" maxlength="600" />
                <button type="submit" class="btn-primary w-full justify-center py-3 text-base">{{ __($versions->isEmpty() ? 'mosque_public.make' : 'mosque_public.make_again') }}</button>
            </form>
        @endif
        <section class="card">
            <h2 class="mb-2 font-semibold">{{ __('mosque_public.history') }}</h2>
            @if ($versions->isEmpty())<p class="text-sm text-gray-600">{{ __('mosque_public.states.none') }}</p>@endif
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($versions as $v)
                    <li class="py-3">
                        <a href="{{ route('panel.mosque_public.show', $v) }}" class="font-semibold text-emerald-800">{{ __('mosque_public.version', ['n' => Display::number($v->version)]) }}: {{ $v->stateLabel() }}</a>
                        @if (in_array((string) $v->getKey(), $stale, true))<span class="font-medium text-red-700">· {{ __('mosque_public.stale') }}</span>@endif
                        <span class="block text-gray-600">{{ $w('prepared', ['who' => $v->preparer?->name ?? $w('somebody'), 'date' => $at($v->prepared_at)]) }}</span>
                        @if ($v->published_at)<span class="block text-gray-600">{{ $w('decided', ['date' => Display::date($v->decided_on), 'posts' => $v->postsLabel()]) }}</span><span class="block text-gray-600">{{ $w('published', ['who' => $v->approver?->name ?? $w('somebody'), 'date' => $at($v->published_at)]) }}</span>@endif
                        @if ($v->closed_at)<span class="block text-gray-600">{{ $w('closed', ['who' => $v->closer?->name ?? $w('somebody'), 'date' => $at($v->closed_at)]) }}</span>@endif
                        @if (filled($v->close_reason))<span class="block text-gray-600">{{ $w('reason', ['reason' => $v->close_reason]) }}</span>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</x-layouts.panel>
