{{-- M80.15 In the form "sold": to whom, out of the talks about this ad; may stay empty. Needs $ad. Added by hand (batch 24). --}}
@if ($people = App\Modules\AdRatings\Support\AdRatingAsks::people($ad))
    <x-form.select name="buyer_chat" :label="__('ad_rating.sold.who')" :options="$people" :help="__('ad_rating.sold.help')" />
@endif
