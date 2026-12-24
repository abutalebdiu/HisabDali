{{-- M51.02 One legal opinion in words. Needs $row. Added by hand (batch 31). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('club_foreign.admin.'.$k, $v); $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')); @endphp
<p class="font-medium">{{ $row->given_by }}, {{ $row->number }}, {{ Display::date($row->issued_on) }}</p>
<p class="whitespace-pre-line break-words text-gray-700">{{ $row->words }}</p>
<p class="text-xs text-gray-600">{{ $w('was_opened', ['time' => $time($row->created_at), 'who' => $row->opener?->name ?? $w('somebody')]) }}</p>
@if ($row->shut_at)<p class="break-words text-xs text-gray-600">{{ $w('was_shut', ['time' => $time($row->shut_at), 'who' => $row->shutter?->name ?? $w('somebody'), 'why' => $row->shut_reason]) }}</p>@endif
