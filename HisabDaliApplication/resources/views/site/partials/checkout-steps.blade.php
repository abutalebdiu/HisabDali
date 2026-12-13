@php use App\Support\Display; @endphp
{{-- Three-step bar for bag → address and payment → done. $step is 0, 1 or 2. --}}
<ol class="flex items-center gap-2 text-sm" aria-label="{{ __('site.checkout.title') }}">
    @foreach (__('site.checkout.steps') as $i => $label)
        <li class="flex min-w-0 flex-1 items-center gap-2">
            <span @class(['grid h-8 w-8 shrink-0 place-items-center rounded-full text-sm font-semibold', 'bg-emerald-600 text-white' => $i <= $step, 'bg-gray-200 text-gray-500' => $i > $step])>@if ($i < $step)✓@else{{ Display::number($i + 1) }}@endif</span>
            <span @class(['min-w-0 truncate', 'font-semibold text-gray-900' => $i === $step, 'text-gray-500' => $i !== $step])>{{ $label }}</span>
            @if (! $loop->last)<span @class(['hidden h-0.5 flex-1 rounded sm:block', 'bg-emerald-600' => $i < $step, 'bg-gray-200' => $i >= $step])></span>@endif
        </li>
    @endforeach
</ol>
