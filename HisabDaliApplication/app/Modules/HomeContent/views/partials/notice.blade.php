{{-- M24.06 The admin's notice over a front page. Needs $page (site or shop). Added by hand (batch 15). --}}
@php $notice = App\Modules\HomeContent\Support\HomeContent::notice($page); @endphp
@if ($notice)
    <div @class(['bg-amber-100 px-4 py-3 text-center text-sm text-amber-950', 'mb-5 rounded-2xl' => $page === 'shop']) role="note">
        @if ($notice['link'])<a href="{{ $notice['link'] }}" @if ($notice['outside']) target="_blank" rel="noopener nofollow" @endif class="font-medium underline">{{ $notice['text'] }}</a>@else{{ $notice['text'] }}@endif
    </div>
@endif
