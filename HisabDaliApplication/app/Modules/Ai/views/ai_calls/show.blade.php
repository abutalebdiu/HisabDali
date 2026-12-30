{{--
    M36.01 One AI call (admin). Added by hand: who, when, which prompt and
    provider, tokens, cost, time taken, whether the reserved request was
    given back, the masked text sent and received (personal data replaced by
    placeholders like [MOBILE_1]; cleared after ai.log_days), the count of
    each kind masked, the hash of the masked input, and the audit rows.
--}}
@php
    use App\Modules\Ai\Support\AiSettings;
    use App\Support\Display;

    $tz = AiSettings::get('timezone');
@endphp

<x-layouts.admin :title="__('ai_calls.singular')">
    @include('ai::partials.nav', ['current' => 'ai_calls'])

    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h1 class="text-xl sm:text-2xl font-semibold flex items-center gap-2">{{ __('ai_calls.singular') }} <span>@include('ai::ai_calls._status', ['call' => $call])</span></h1>
        <a href="{{ route('admin.ai_calls.index') }}" class="btn-secondary">{{ __('ui.back_to_list') }}</a>
    </div>

    <dl class="card grid gap-x-6 gap-y-3 sm:grid-cols-[12rem_1fr] text-sm">
        <dt class="font-medium text-gray-600">{{ __('ai_calls.fields.created_at') }}</dt>
        <dd>{{ Display::date($call->created_at) }} {{ $call->created_at?->timezone($tz)->format('H:i:s') }}</dd>
        <dt class="font-medium text-gray-600">{{ __('ai_calls.fields.business') }}</dt>
        <dd>{{ $call->business?->name ?? __('ai_usage.people') }}</dd>
        <dt class="font-medium text-gray-600">{{ __('ai_calls.fields.user') }}</dt>
        <dd>{{ $call->user?->name ?? '—' }}</dd>
        <dt class="font-medium text-gray-600">{{ __('ai_calls.fields.feature') }}</dt>
        <dd class="font-mono">{{ $call->feature }}</dd>
        <dt class="font-medium text-gray-600">{{ __('ai_calls.fields.prompt') }}</dt>
        <dd class="font-mono">
            @if ($call->prompt)
                <a href="{{ route('admin.ai_prompts.show', $call->prompt) }}" class="text-indigo-700 hover:underline">{{ $call->promptLabel() }}</a>
            @else
                {{ $call->promptLabel() ?? '—' }}
            @endif
        </dd>
        <dt class="font-medium text-gray-600">{{ __('ai_calls.fields.provider') }}</dt>
        <dd class="font-mono">{{ $call->provider }}@if ($call->model) · {{ $call->model }}@endif</dd>
        <dt class="font-medium text-gray-600">{{ __('ai_calls.fields.tokens') }}</dt>
        <dd>{{ __('ai_calls.tokens_split', ['in' => Display::number((string) $call->input_tokens), 'out' => Display::number((string) $call->output_tokens)]) }}</dd>
        <dt class="font-medium text-gray-600">{{ __('ai_calls.fields.cost') }}</dt>
        <dd>
            @if ($call->cost_usd === null)
                {{ __('ai_calls.cost_unknown') }}
            @else
                ${{ Display::number(rtrim(rtrim(number_format((float) $call->cost_usd, 6, '.', ''), '0'), '.')) }}
                @if ($call->cost_paisa > 0) · {{ Display::money($call->cost_paisa / 100) }}@endif
            @endif
        </dd>
        <dt class="font-medium text-gray-600">{{ __('ai_calls.fields.latency_ms') }}</dt>
        <dd>{{ $call->latency_ms !== null ? Display::number((string) $call->latency_ms) : '—' }}</dd>
        <dt class="font-medium text-gray-600">{{ __('ai_calls.fields.refunded') }}</dt>
        <dd>{{ $call->refunded ? __('ai_calls.yes') : __('ai_calls.no') }}</dd>
        <dt class="font-medium text-gray-600">{{ __('ai_calls.fields.masked_counts') }}</dt>
        <dd>
            @php $sides = array_filter(array_intersect_key((array) $call->masked_counts, ['input' => 1, 'output' => 1])); @endphp
            @forelse ($sides as $side => $kinds)
                <span class="block">{{ __('ai_calls.side.'.$side) }}:
                    @foreach ((array) $kinds as $kind => $n)
                        {{ __('ai_calls.mask_kinds.'.$kind) }} {{ Display::number((string) $n) }}@if (! $loop->last) · @endif
                    @endforeach
                </span>
            @empty
                {{ __('ai_calls.none_masked') }}
            @endforelse
        </dd>
        <dt class="font-medium text-gray-600">{{ __('ai_calls.fields.masked_input_hash') }}</dt>
        <dd class="font-mono text-xs break-all">{{ $call->masked_input_hash ?? '—' }}</dd>
        @if ($call->client_request_id)
            <dt class="font-medium text-gray-600">{{ __('ai_calls.fields.client_request_id') }}</dt>
            <dd class="font-mono text-xs break-all">{{ $call->client_request_id }}</dd>
        @endif
    </dl>

    <section class="card mt-4">
        <h2 class="font-semibold text-gray-900">{{ __('ai_calls.masked_texts') }}</h2>
        <p class="mt-1 text-xs text-gray-500">{{ __('ai_calls.masked_help') }}</p>
        @if ($call->text_purged_at)
            <p class="mt-3 text-sm text-gray-600">{{ __('ai_calls.text_purged', ['date' => Display::date($call->text_purged_at)]) }}</p>
        @else
            <h3 class="mt-3 text-sm font-medium text-gray-700">{{ __('ai_calls.fields.masked_input') }}</h3>
            <pre class="mt-1 whitespace-pre-wrap rounded-lg bg-gray-50 p-3 font-mono text-xs text-gray-800">{{ $call->masked_input ?? '—' }}</pre>
            <h3 class="mt-3 text-sm font-medium text-gray-700">{{ __('ai_calls.fields.masked_output') }}</h3>
            <pre class="mt-1 max-h-96 overflow-auto whitespace-pre-wrap rounded-lg bg-gray-50 p-3 font-mono text-xs text-gray-800">{{ $call->masked_output ?? '—' }}</pre>
        @endif
    </section>

    @if ($history->isNotEmpty())
        <section class="card mt-4">
            <h2 class="font-semibold text-gray-900 mb-2">{{ __('ai_calls.history') }}</h2>
            <ul class="space-y-1 text-sm">
                @foreach ($history as $row)
                    <li><span class="font-mono text-xs text-gray-500">{{ $row->event }}</span> · {{ $row->summary }}</li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.admin>
