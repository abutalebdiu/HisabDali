{{-- M35.02 The facts of one code. Needs $page (QrPage::of); $live = the owner's live look, where every field is here and the switches hide it. Added by hand (batch 18). --}}
@php $live = $live ?? false; @endphp
<p class="kind">{{ $page['kind'] }}</p>
<h1>{{ $page['title'] }}</h1>
<dl>
    @foreach ($page['rows'] as $row)
        @continue($live && ($row['empty'] ?? false) && ($row['fixed'] ?? false))
        <div class="fact" @if ($live && ! ($row['fixed'] ?? false)) data-field="{{ $row['key'] }}" @if (! $row['on']) hidden @endif @endif>
            <dt>{{ $row['label'] }}</dt>
            @if ($row['empty'] ?? false)
                <dd class="note">{{ __('qr_codes.live.'.($row['why'] ?? 'empty')) }}</dd>
            @else
                <dd @class(['lines' => $row['key'] === 'salon_prices', 'good' => $row['tone'] === 'good', 'bad' => $row['tone'] === 'bad'])>@if ($row['url'])<a href="{{ $row['url'] }}" rel="nofollow noopener" @if ($live) target="_blank" @endif>{{ $row['value'] }}</a>@else{{ $row['value'] }}@endif
                    @isset($row['day'])
                        @if ($live)<span data-field="papers_day" @if (! $row['day']['on']) hidden @endif>· {{ $row['day']['text'] }}</span>@elseif ($row['day']['on'])<span>· {{ $row['day']['text'] }}</span>@endif
                    @endisset
                </dd>
                @if ($row['note'])<p class="note">{{ $row['note'] }}</p>@endif
            @endif
        </div>
    @endforeach
</dl>
@if ($page['notes'] !== [])
    <div class="trail">@foreach ($page['notes'] as $note)<div>{{ $note }}</div>@endforeach</div>
@endif
