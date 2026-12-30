{{-- M80.18 One opinion in words: from whom, what it says, the written answer, who opened and shut it. Needs $row. Added by hand (batch 48). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('safe_deals_admin.gate.'.$k, $v); $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')); @endphp
<p class="font-medium">{{ $row->lawyer }}, {{ $w('row.on', ['day' => Display::date($row->opinion_on)]) }}</p>
<p class="whitespace-pre-line break-words text-gray-700">{{ $row->words }}</p>
<p class="break-words text-gray-700">{{ $w('from.'.$row->answer_from) }}: {{ $row->answer_ref }}</p>
<p class="text-xs text-gray-600">{{ $w('row.opened', ['time' => $time($row->created_at), 'who' => $row->opener?->name ?? $w('row.somebody')]) }}</p>
@if ($row->shut_at)<p class="break-words text-xs text-gray-600">{{ $w('row.was_shut', ['time' => $time($row->shut_at), 'who' => $row->shutter?->name ?? $w('row.somebody'), 'why' => $row->shut_reason]) }}</p>@endif
