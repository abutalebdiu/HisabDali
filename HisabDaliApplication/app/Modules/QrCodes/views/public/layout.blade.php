{{-- M35.02 Shell of the public QR pages: no script, font or picture to load. Sections: title, body. Added by hand (batch 18). --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<meta name="referrer" content="same-origin">
<title>@yield('title') · HisabDali</title>
@include('qr_codes::public._style')
<style>
body{margin:0;background:#f3f4f6}
.qrp{max-width:460px;margin:0 auto;padding:14px}
.qrp .top,.qrp .end{display:flex;justify-content:space-between;gap:10px;font-size:14px;margin:0 2px 12px}
.qrp .end{display:block;margin:14px 2px 0;color:#6b7280;font-size:13px}
.qrp .top a,.qrp .end a{color:#047857}
.qrp input{font:inherit;font-size:20px;width:100%;box-sizing:border-box;padding:10px;border:1px solid #9ca3af;border-radius:10px;letter-spacing:1px}
.qrp button{font:inherit;font-weight:600;width:100%;margin-top:10px;padding:11px;border:0;border-radius:10px;background:#059669;color:#fff}
</style>
</head>
<body>
<div class="qrp">
    <div class="top"><a href="{{ route('home') }}"><x-brand.mark width="24" height="24" style="vertical-align:middle;margin-right:6px" /><strong>HisabDali</strong></a>
        @if (app()->getLocale() === 'en')<a href="{{ route('locale.switch', 'bn') }}" lang="bn">বাংলা</a>@else<a href="{{ route('locale.switch', 'en') }}" lang="en">English</a>@endif</div>
    <main class="box">@yield('body')</main>
    <div class="end">@yield('end')</div>
</div>
</body>
</html>
