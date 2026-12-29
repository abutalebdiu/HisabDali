{{-- M74.03 On the page of the SMS of a coaching centre: the two switches of the SMS on lessons missed, both off at the start. Needs $settings (MessageSettings::of). Added by hand (batch 44). --}}
@php use App\Modules\EduDays\Support\AbsentSms; use App\Modules\EduDays\Support\DaySettings; use App\Support\Access\CurrentBusiness; use App\Support\Display; @endphp
<x-form.checkbox name="absent" :label="__('edu_days.sms.by_hand')" :checked="$settings['absent']" :help="__('edu_days.sms.by_hand_help')" />
<x-form.checkbox name="absent_self" :label="__('edu_days.sms.by_itself')" :checked="$settings['absent_self']" :help="__('edu_days.sms.by_itself_help', ['n' => Display::number(DaySettings::get('sms_after'))])" />
<div class="text-sm"><p class="text-gray-600">{{ __('edu_days.sms.example') }}:</p><p class="mt-1 rounded-lg bg-gray-50 px-3 py-2">{{ AbsentSms::example(CurrentBusiness::get()) }}</p></div>
