{{-- M36.04 The part of the admin's AI quality page about questions: numbers only. @include('ai_questions::partials.quality', ['from' => $from, 'to' => $to]). Added by hand (batch 16). --}}
@php
    use App\Modules\AiQuestions\Support\Questions; use App\Support\Display;
    $asked = Questions::counts($from, $to);
@endphp
<section class="card mb-4" id="questions">
    <h2 class="font-semibold text-gray-900">{{ __('ai_questions.quality.title') }}</h2>
    <p class="mb-2 text-xs text-gray-500">{{ __('ai_questions.quality.help') }}</p>
    @if ($asked['tools'] === [])
        <p class="text-sm text-gray-600">{{ __('ai_questions.quality.none') }}</p>
    @else
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('ai_questions.quality.tool') }}</th>@foreach (['asked', 'good', 'bad'] as $k)<th class="!text-right">{{ __('ai_questions.quality.'.$k) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($asked['tools'] as $tool => $row)
                        <tr><td>{{ __('ai_questions.tools.'.$tool) }}</td>@foreach (['asked', 'good', 'bad'] as $k)<td class="text-right">{{ Display::number($row[$k]) }}</td>@endforeach</tr>
                    @endforeach
                    <tr class="font-semibold"><td>{{ __('ai_questions.quality.total') }}</td>@foreach (['asked', 'good', 'bad'] as $k)<td class="text-right">{{ Display::number($asked['total'][$k]) }}</td>@endforeach</tr>
                </tbody>
            </table>
        </div>
    @endif
</section>
