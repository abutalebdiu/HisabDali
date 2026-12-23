{{-- M47.04 Name, mobile, kind, login, usual pay. Needs $p (FreeTeamPerson or null), $logins. Added by hand (batch 29). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<div class="grid gap-3 sm:grid-cols-2">
    <x-form.text name="name" :label="__('free_team.fields.name')" :value="$p?->name()" maxlength="100" required />
    <x-form.mobile name="mobile" :label="__('free_team.fields.mobile')" :value="$p?->party?->mobile" />
    <x-form.select name="kind" :label="__('free_team.fields.kind')" :options="__('free_team.kinds')" :value="$p?->kind ?? 'member'" :help="__('free_team.people.kind_help')" required />
    <x-form.text name="skill" :label="__('free_team.fields.skill')" :value="$p?->skill" maxlength="80" />
    <x-form.number name="hour" id="person_hour" :label="__('free_team.fields.usual_hour')" :value="$p?->hour_paisa ? Money::toTaka($p->hour_paisa) : null" :help="__('free_team.people.hour_help')" />
    <x-form.number name="percent" id="person_percent" :label="__('free_team.fields.usual_percent')" :value="$p?->percent_bp ? Money::toTaka($p->percent_bp) : null" />
    @if ($logins !== [] || $p?->membership_id)<x-form.select name="membership_id" :label="__('free_team.fields.membership_id')" :options="['' => __('free_team.people.no_login')] + $logins" :value="$p?->membership_id" :help="__('free_team.people.login_help')" />@endif
    <x-form.text name="note" id="person_note" :label="__('free_team.fields.note')" :value="$p?->note" maxlength="200" />
</div>
