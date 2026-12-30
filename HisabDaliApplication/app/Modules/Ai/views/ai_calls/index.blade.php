{{--
    M36.01 AI call log (admin). Added by hand: one row per call to the AI
    gateway, newest first, with filters (business name, feature, status,
    error, prompt, provider, dates). Shows no text here; a call's page shows
    the masked text only (no personal data is ever stored, FR-M36.01-07).
--}}
@php
    use App\Modules\Ai\Models\AiCall;
    use App\Modules\Ai\Support\AiGateway;
    use App\Modules\Ai\Support\AiSettings;
    use App\Support\Display;

    $active = array_filter($filters, fn ($v) => $v !== null && $v !== '');
@endphp

<x-layouts.admin :title="__('ai_calls.title')">
    @include('ai::partials.nav', ['current' => 'ai_calls'])

    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('ai_calls.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-3xl">{{ __('ai_calls.intro', ['days' => Display::number((string) AiSettings::get('log_days'))]) }}</p>

    <form method="GET" action="{{ route('admin.ai_calls.index') }}" class="card mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" role="search">
        <div>
            <label for="q" class="label">{{ __('ai_calls.fields.business') }}</label>
            <input type="search" id="q" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('ai_calls.search_placeholder') }}" class="input">
        </div>
        <div>
            <label for="feature" class="label">{{ __('ai_calls.fields.feature') }}</label>
            <select id="feature" name="feature" class="input">
                <option value="">{{ __('ai_calls.all') }}</option>
                @foreach ($features as $f)<option value="{{ $f }}" @selected($filters['feature'] === $f)>{{ $f }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="status" class="label">{{ __('ai_calls.fields.status') }}</label>
            <select id="status" name="status" class="input">
                <option value="">{{ __('ai_calls.all') }}</option>
                @foreach (AiCall::STATUSES as $s)<option value="{{ $s }}" @selected($filters['status'] === $s)>{{ __('ai_calls.options.status.'.$s) }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="error" class="label">{{ __('ai_calls.fields.error') }}</label>
            <select id="error" name="error" class="input">
                <option value="">{{ __('ai_calls.all') }}</option>
                @foreach ($errorCodes as $e)<option value="{{ $e }}" @selected($filters['error'] === $e)>{{ __('ai_calls.options.error.'.$e) }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="prompt" class="label">{{ __('ai_calls.fields.prompt') }}</label>
            <select id="prompt" name="prompt" class="input">
                <option value="">{{ __('ai_calls.all') }}</option>
                @foreach (AiSettings::list('prompt_keys') as $k)<option value="{{ $k }}" @selected($filters['prompt'] === $k)>{{ $k }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="provider" class="label">{{ __('ai_calls.fields.provider') }}</label>
            <select id="provider" name="provider" class="input">
                <option value="">{{ __('ai_calls.all') }}</option>
                @foreach (array_keys(AiGateway::PROVIDERS) as $p)<option value="{{ $p }}" @selected($filters['provider'] === $p)>{{ $p }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="from" class="label">{{ __('ai_calls.from') }}</label>
            <input type="date" id="from" name="from" value="{{ $filters['from'] }}" class="input">
        </div>
        <div>
            <label for="to" class="label">{{ __('ai_calls.to') }}</label>
            <input type="date" id="to" name="to" value="{{ $filters['to'] }}" class="input">
        </div>
        <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-4">
            <button type="submit" class="btn-primary">{{ __('ai_calls.filter') }}</button>
            @if ($active !== [])
                <a href="{{ route('admin.ai_calls.index') }}" class="btn-link">{{ __('ui.clear') }}</a>
            @endif
        </div>
    </form>

    @if ($calls->isEmpty())
        <p class="card text-gray-600">{{ $active === [] ? __('ai_calls.empty') : __('ui.no_match') }}</p>
    @else
        <div class="space-y-2 sm:hidden">
            @foreach ($calls as $call)
                <a href="{{ route('admin.ai_calls.show', $call) }}" class="card !p-4 block">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-medium text-gray-900">{{ $call->business?->name ?? __('ai_usage.people') }}</p>
                            <p class="text-xs text-gray-500">{{ Display::date($call->created_at) }} {{ $call->created_at?->timezone(AiSettings::get('timezone'))->format('H:i') }} · {{ $call->feature }}</p>
                            <p class="text-xs text-gray-500">{{ $call->user?->name ?? '—' }} · {{ __('ai_calls.tokens_n', ['n' => Display::number((string) ($call->input_tokens + $call->output_tokens))]) }}</p>
                        </div>
                        <div class="text-right">@include('ai::ai_calls._status', ['call' => $call])</div>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="card overflow-x-auto p-0 hidden sm:block">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('ai_calls.fields.created_at') }}</th>
                        <th>{{ __('ai_calls.fields.business') }}</th>
                        <th>{{ __('ai_calls.fields.user') }}</th>
                        <th>{{ __('ai_calls.fields.feature') }}</th>
                        <th>{{ __('ai_calls.fields.prompt') }}</th>
                        <th>{{ __('ai_calls.fields.status') }}</th>
                        <th class="text-right">{{ __('ai_calls.fields.tokens') }}</th>
                        <th class="text-right">{{ __('ai_calls.fields.latency_ms') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($calls as $call)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('admin.ai_calls.show', $call) }}" class="text-indigo-700 hover:underline">{{ Display::date($call->created_at) }} {{ $call->created_at?->timezone(AiSettings::get('timezone'))->format('H:i') }}</a></td>
                            <td>{{ $call->business?->name ?? __('ai_usage.people') }}</td>
                            <td>{{ $call->user?->name ?? '—' }}</td>
                            <td class="font-mono text-xs">{{ $call->feature }}</td>
                            <td class="font-mono text-xs">{{ $call->promptLabel() ?? '—' }}</td>
                            <td>@include('ai::ai_calls._status', ['call' => $call])</td>
                            <td class="text-right">{{ Display::number((string) ($call->input_tokens + $call->output_tokens)) }}</td>
                            <td class="text-right">{{ $call->latency_ms !== null ? Display::number((string) $call->latency_ms) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $calls->links() }}</div>
    @endif
</x-layouts.admin>
