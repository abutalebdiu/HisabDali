{{-- Question list that opens one answer at a time (no JavaScript). @include('site.partials.faq', ['items' => [['q' => ..., 'a' => ...]]]) --}}
<div class="space-y-3">
    @foreach ($items as $faq)
        <details class="group rounded-xl border border-gray-200 bg-white px-5 py-4 shadow-sm">
            <summary class="flex cursor-pointer items-center justify-between gap-4 font-medium text-gray-900">
                <span>{{ $faq['q'] }}</span>
                <span class="text-emerald-600 transition group-open:rotate-45">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-5 w-5'])</span>
            </summary>
            <p class="mt-3 text-sm leading-relaxed text-gray-600">{{ $faq['a'] }}</p>
        </details>
    @endforeach
</div>
