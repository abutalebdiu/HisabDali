{{-- M32.07 The credit book: every change with what was left after it. Shared by the panel and the admin page. Added by hand. --}}
@php
    use App\Modules\AiCredits\Support\AiCreditSettings;
    use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '';
@endphp
@if ($entries->isEmpty())
    <p class="card text-center py-8 text-gray-600">{{ __('ai_credits.book.empty') }}</p>
@else
    <ul class="grid grid-cols-1 gap-3 sm:hidden">
        @foreach ($entries as $entry)
            <li class="card !p-4">
                <span class="flex items-start justify-between gap-2">
                    <span class="font-medium">{{ __('ai_credits.reasons.'.$entry->reason) }}</span>
                    <span @class(['shrink-0 font-semibold', 'text-rose-700' => $entry->change < 0, 'text-emerald-700' => $entry->change > 0])>{{ $entry->change > 0 ? '+' : '−' }}{{ Display::quantity(abs($entry->change)) }}</span>
                </span>
                <span class="block text-xs text-gray-500 mt-0.5">{{ $time($entry->created_at) }} · {{ __('ai_credits.book.after') }} {{ Display::quantity($entry->balance_after) }}</span>
                @if ($entry->feature || $entry->note)
                    <span class="block text-xs text-gray-600 mt-0.5">{{ $entry->feature ? AiCreditSettings::featureLabel($entry->feature) : $entry->note }}</span>
                @endif
            </li>
        @endforeach
    </ul>

    <div class="card overflow-x-auto p-0 hidden sm:block">
        <table class="table">
            <thead>
                <tr>
                    <th>{{ __('ai_credits.book.when') }}</th>
                    <th>{{ __('ai_credits.book.reason') }}</th>
                    <th class="text-right">{{ __('ai_credits.book.change') }}</th>
                    <th class="text-right">{{ __('ai_credits.book.after') }}</th>
                    <th>{{ __('ai_credits.book.note') }}</th>
                    <th>{{ __('ai_credits.book.who') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($entries as $entry)
                    <tr>
                        <td class="whitespace-nowrap">{{ $time($entry->created_at) }}</td>
                        <td>{{ __('ai_credits.reasons.'.$entry->reason) }}</td>
                        <td @class(['text-right whitespace-nowrap', 'text-rose-700' => $entry->change < 0, 'text-emerald-700' => $entry->change > 0])>{{ $entry->change > 0 ? '+' : '−' }}{{ Display::quantity(abs($entry->change)) }}</td>
                        <td class="text-right">{{ Display::quantity($entry->balance_after) }}</td>
                        <td class="text-sm text-gray-600">{{ $entry->feature ? AiCreditSettings::featureLabel($entry->feature) : $entry->note }}</td>
                        <td class="text-sm text-gray-600">{{ in_array($entry->reason, ['use', 'give_back'], true) ? ($entry->creator?->name ?? '—') : 'HisabDali' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $entries->links() }}</div>
@endif
