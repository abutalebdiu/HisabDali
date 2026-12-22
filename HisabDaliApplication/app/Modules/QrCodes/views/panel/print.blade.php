{{--
    M35.01 Sticker sheets on A4: the picture, the name, the record's own code,
    and the number for typing by hand. The words on the stickers are in Bangla
    unless English is asked for. Needs $pages, $layout, $size, $words, $labels,
    $left, $copies, $skip, $ids, $pictures, $business. Added by hand (batch 18).
--}}
@php
    use App\Modules\QrCodes\Support\QrSettings; use App\Modules\QrCodes\Support\QrSheet; use App\Support\Display;
    $big = ['small' => [7, 8], 'medium' => [10, 10], 'large' => [15, 13], 'full' => [34, 24]][$size];
    $bn = fn (string $text) => $words === 'bn' ? strtr($text, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']) : $text;
    $site = preg_replace('~^https?://~', '', route('qr.find'));
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('qr_codes.print.title') }} · {{ $business->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Noto Sans Bengali", "Hind Siliguri", "SolaimanLipi", Arial, sans-serif; color: #000; background: #f3f4f6; }
        .tools { max-width: 210mm; margin: 12px auto; font-size: 14px; }
        .tools form { display: flex; flex-wrap: wrap; gap: 8px; align-items: end; }
        .tools label { display: grid; gap: 2px; }
        .tools input, .tools select, .tools button, .tools a { font: inherit; padding: 6px 10px; border: 1px solid #9ca3af; border-radius: 6px; background: #fff; color: #111; text-decoration: none; }
        .tools input { width: 6em; }
        .tools button.go { background: #059669; border-color: #059669; color: #fff; }
        .note { color: #92400e; }
        .page { width: 210mm; height: 296mm; margin: 0 auto 8mm; padding: {{ (float) QrSettings::get('page_margin') }}mm; background: #fff; overflow: hidden; display: grid;
            grid-template-columns: repeat({{ $layout['cols'] }}, {{ $layout['width'] }}mm); grid-auto-rows: {{ $layout['height'] }}mm; gap: {{ (float) QrSettings::get('gap') }}mm; align-content: start; }
        .one { border: 1px dashed #bbb; overflow: hidden; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; line-height: 1.2; padding: 1mm; }
        .one.none { border-color: #eee; }
        .one svg { display: block; flex: none; }
        .one .name { font-size: {{ $big[0] }}pt; font-weight: 700; max-width: 100%; max-height: 2.5em; overflow: hidden; overflow-wrap: anywhere; }
        .one .own { font-size: {{ $big[1] * 0.85 }}pt; }
        .one .number { font-size: {{ $big[1] }}pt; font-weight: 700; letter-spacing: .3px; white-space: nowrap; }
        .one .how { font-size: {{ $big[1] * 0.75 }}pt; white-space: nowrap; }
        @page { size: A4; margin: 0; }
        @media print { body { background: #fff; } .tools { display: none; } .page { margin: 0; page-break-after: always; } .page:last-child { page-break-after: auto; } .one { border-color: #ddd; } }
    </style>
</head>
<body>
    <div class="tools">
        @if ($left > 0)<p class="note">{{ __('qr_codes.print.left', ['count' => Display::number($left)]) }}</p>@endif
        <form method="GET" action="{{ route('panel.qr_codes.print') }}">
            @foreach ($ids as $id)<input type="hidden" name="codes[]" value="{{ $id }}">@endforeach
            <label>{{ __('qr_codes.fields.size') }}<select name="size">@foreach (QrSheet::SIZES as $s)<option value="{{ $s }}" @selected($s === $size)>{{ __('qr_codes.print.sizes.'.$s) }} ({{ Display::number(QrSheet::layout($s)['per_page']) }})</option>@endforeach</select></label>
            <label>{{ __('qr_codes.fields.copies') }}<input name="copies" inputmode="numeric" value="{{ Display::number($copies) }}"></label>
            <label>{{ __('qr_codes.fields.skip') }}<input name="skip" inputmode="numeric" value="{{ Display::number($skip) }}"></label>
            <label>{{ __('qr_codes.fields.words') }}<select name="words"><option value="bn" @selected($words === 'bn')>বাংলা</option><option value="en" @selected($words === 'en')>English</option></select></label>
            <button type="submit">{{ __('qr_codes.print.again') }}</button>
            <button type="button" class="go" onclick="window.print()">{{ __('qr_codes.print.button') }}</button>
            <a href="{{ route('panel.qr_codes.index') }}">{{ __('qr_codes.title') }}</a>
        </form>
        <p>{{ __('qr_codes.print.paper') }}</p>
    </div>
    @foreach ($pages as $page)
        <div class="page">
            @foreach ($page as $code)
                @if ($code === null)
                    <div class="one none"></div>
                @else
                    @php $label = $labels[(string) $code->id]; @endphp
                    <div class="one">
                        {!! $pictures[(string) $code->id] !!}
                        <div class="name">{{ $label['name'] }}</div>
                        @if ($label['code'] !== '')<div class="own">{{ $label['code'] }}</div>@endif
                        <div class="number">{{ $bn(trim(chunk_split($code->number, 4, ' '))) }}</div>
                        @if ($size !== 'small')<div class="how">{{ __('qr_codes.print.scan', [], $words) }}</div>@endif
                        @if (in_array($size, ['large', 'full'], true))<div class="how">{{ __('qr_codes.print.type', ['site' => $site], $words) }}</div>@endif
                    </div>
                @endif
            @endforeach
        </div>
    @endforeach
</body>
</html>
