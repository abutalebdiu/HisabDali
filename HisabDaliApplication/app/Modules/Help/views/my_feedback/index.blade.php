{{--
    M01.07 "আমার মতামত" in the web panel (FR-M01.07-16), added by hand: only the person's own
    messages, newest first, with the date, kind, a short preview, the status and the reply from
    HisabDali. Article votes are not listed. Cards on a phone, a table from sm up.
--}}
@php
    use App\Support\Display;
    use App\Modules\Help\Support\HelpSettings;
    $tz = (string) HelpSettings::get('feedback.day_timezone');
    $chars = (int) HelpSettings::get('feedback.preview_chars');
    $tone = fn (?string $s) => match ($s) {
        'answered' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'closed' => 'bg-gray-100 text-gray-600 ring-gray-200',
        default => 'bg-amber-50 text-amber-700 ring-amber-200',
    };
@endphp

<x-layouts.panel :title="__('feedback.my_title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('feedback.my_title') }}</h1>
        <div class="flex gap-2">
            <a href="{{ route('panel.feedback.create') }}" class="btn-primary">{{ __('feedback.new') }}</a>
            <a href="{{ route('panel.help.index') }}" class="btn-secondary">{{ __('help.title') }}</a>
        </div>
    </div>

    @if ($feedback->isEmpty())
        <p class="card text-sm text-gray-600">{{ __('feedback.my_empty') }}</p>
    @else
        {{-- Phone: cards. --}}
        <div class="space-y-3 sm:hidden">
            @foreach ($feedback as $item)
                <div class="card !p-4">
                    <div class="flex items-center justify-between gap-2 text-xs text-gray-500">
                        <span>{{ Display::date($item->created_at?->copy()->timezone($tz)) }} · {{ __('feedback.options.category.'.$item->category) }}</span>
                        <span class="rounded-full px-2 py-0.5 ring-1 ring-inset {{ $tone($item->status) }}">{{ __('feedback.options.status.'.$item->status) }}</span>
                    </div>
                    <p class="mt-2 text-gray-900 whitespace-pre-line">{{ $item->message }}</p>
                    @if ($item->reply_text)
                        <div class="mt-3 rounded-lg bg-emerald-50 p-3 text-sm">
                            <p class="font-medium text-emerald-800">{{ __('feedback.reply_from_us') }}</p>
                            <p class="text-gray-800 whitespace-pre-line">{{ $item->reply_text }}</p>
                        </div>
                    @else
                        <p class="mt-2 text-xs text-gray-500">{{ __('feedback.no_reply_yet') }}</p>
                    @endif
                </div>
            @endforeach
        </div>

        {{-- From sm up: a table. --}}
        <div class="hidden sm:block card p-0 overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-gray-600">
                    <tr>
                        <th class="px-4 py-2 font-medium">{{ __('feedback.fields.created_at') }}</th>
                        <th class="px-4 py-2 font-medium">{{ __('feedback.fields.category') }}</th>
                        <th class="px-4 py-2 font-medium">{{ __('feedback.fields.message') }}</th>
                        <th class="px-4 py-2 font-medium">{{ __('feedback.fields.status') }}</th>
                        <th class="px-4 py-2 font-medium">{{ __('feedback.fields.reply_text') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($feedback as $item)
                        <tr class="align-top">
                            <td class="px-4 py-3 whitespace-nowrap">{{ Display::date($item->created_at?->copy()->timezone($tz)) }}</td>
                            <td class="px-4 py-3">{{ __('feedback.options.category.'.$item->category) }}</td>
                            <td class="px-4 py-3" title="{{ $item->message }}">{{ $item->preview($chars) }}</td>
                            <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-xs ring-1 ring-inset {{ $tone($item->status) }}">{{ __('feedback.options.status.'.$item->status) }}</span></td>
                            <td class="px-4 py-3 whitespace-pre-line">{{ $item->reply_text ?? __('feedback.no_reply_yet') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $feedback->links() }}</div>
    @endif
</x-layouts.panel>
