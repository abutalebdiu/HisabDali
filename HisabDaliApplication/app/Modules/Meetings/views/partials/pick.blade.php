{{--
    M49.06 Which meeting agreed to it: a select of the meetings that took place. For forms of other modules.
        @include('meetings::partials.pick', ['value' => $row->meeting_id, 'name' => 'meeting_id', 'label' => ..., 'help' => ...])
    All are optional; shows nothing when no meeting was held yet or the person may not see meetings. Check what comes back with Meetings::held(). Added by hand (batch 31).
--}}
@php
    $meetingChoices = \App\Modules\CommunityPeople\Support\CommunityAccess::allows('meeting.view') ? \App\Modules\Meetings\Support\Meetings::options(\App\Support\Access\CurrentBusiness::get(), $value ?? null) : [];
@endphp
@if ($meetingChoices !== [])<x-form.select :name="$name ?? 'meeting_id'" :label="$label ?? __('meetings.pick.label')" :options="$meetingChoices" :value="$value ?? null" :help="$help ?? __('meetings.pick.help')" />@endif
