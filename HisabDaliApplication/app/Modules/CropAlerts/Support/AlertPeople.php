<?php

namespace App\Modules\CropAlerts\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\CropAlerts\Models\CropAlertPerson;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M28.02 Who gets the alerts by SMS: up to five people, members of the
 * business or people of its own list (a worker, a neighbour), each only
 * after it was ticked that the person agrees. The only writer of
 * crop_alert_people. The audit log has the name, never the number.
 * Added by hand (batch 25).
 */
final class AlertPeople
{
    /** @return Collection<int, CropAlertPerson> */
    public static function of(Business $business): Collection
    {
        return CropAlertPerson::query()->withoutGlobalScope('business')->with(['membership', 'party'])->where('business_id', $business->getKey())->orderBy('created_at')->orderBy('id')->get();
    }

    /**
     * Those who can be chosen: "m:<id>" members, "p:<id>" people of the list.
     *
     * @return array{members: array<string, string>, parties: array<string, string>, more: bool}
     */
    public static function choices(Business $business, ?string $search = null): array
    {
        $there = self::of($business);
        $most = 50;
        $members = Membership::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Membership::ACTIVE)->whereNotNull('mobile')->where('mobile', '!=', '')
            ->whereNotIn('id', $there->pluck('membership_id')->filter())->orderBy('name')->get();
        $parties = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereNotNull('mobile')->where('mobile', '!=', '')->where('sms_opt_out', false)
            ->whereNotIn('id', $there->pluck('party_id')->filter())
            ->when(filled($search), fn ($q) => $q->search($search))->orderBy('name')->limit($most + 1)->get();

        return [
            'members' => $members->mapWithKeys(fn (Membership $m) => ['m:'.$m->getKey() => $m->name])->all(),
            'parties' => $parties->take($most)->mapWithKeys(fn (Party $p) => ['p:'.$p->getKey() => $p->name])->all(),
            'more' => $parties->count() > $most,
        ];
    }

    /** @throws AlertException too_many, not_here, no_mobile, there, agree */
    public static function add(Business $business, string $who, bool $agrees, ?User $by): CropAlertPerson
    {
        if (! $agrees) {
            throw new AlertException('agree', [], 'agrees');
        }

        [$kind, $id] = array_pad(explode(':', $who, 2), 2, '');

        return DB::transaction(function () use ($business, $kind, $id, $by) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $column = $kind === 'm' ? 'membership_id' : 'party_id';
            $target = $kind === 'm'
                ? Membership::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Membership::ACTIVE)->find($id)
                : Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($id);
            $there = CropAlertPerson::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());

            $why = match (true) {
                $target === null => 'not_here',
                (clone $there)->where($column, $id)->exists() => 'there',
                (clone $there)->count() >= (int) AlertSettings::get('people_max') => 'too_many',
                default => null,
            };

            if ($why !== null) {
                throw new AlertException($why, ['max' => Display::number((int) AlertSettings::get('people_max'))], 'who');
            }

            $person = (new CropAlertPerson)->forceFill(['business_id' => $business->getKey(), $column => $id, 'agreed_at' => now(), 'created_by' => $by?->getKey()]);

            if ($person->mobile() === null) {
                throw new AlertException('no_mobile', [], 'who');
            }

            $person->save();
            Audit::record('agri.weather.alert.person_added', $business, summary: __('crop_alerts.audit.person_added', ['name' => $person->name()], 'bn'), business: $business);

            return $person;
        });
    }

    public static function remove(CropAlertPerson $person, Business $business): void
    {
        $name = $person->name();
        $person->delete();
        Audit::record('agri.weather.alert.person_removed', $business, summary: __('crop_alerts.audit.person_removed', ['name' => $name], 'bn'), business: $business);
    }
}
