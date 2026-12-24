<?php

namespace App\Modules\CoopMembers\Support;

use App\Models\Business;
use App\Modules\CoopMembers\Models\CoopGroup;
use App\Modules\CoopMembers\Models\CoopMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M49.01 The own list of groups or days of collection; the only writer of coop_groups. Added by hand (batch 30). */
final class Groups
{
    /** Those in use, by name. @return Collection<int, CoopGroup> */
    public static function active(Business $business): Collection
    {
        return self::query($business)->whereNull('archived_at')->orderBy('name')->get();
    }

    /** id => name for a picker. @return array<string, string> */
    public static function options(Business $business, ?string $keep = null): array
    {
        return self::query($business)->where(fn ($q) => $q->whereNull('archived_at')->when($keep !== null && Str::isUuid($keep), fn ($w) => $w->orWhere('id', $keep)))->orderBy('name')->get()->mapWithKeys(fn (CoopGroup $g) => [(string) $g->getKey() => $g->label()])->all();
    }

    public static function find(Business $business, ?string $id): ?CoopGroup
    {
        return $id !== null && Str::isUuid($id) ? self::query($business)->find($id) : null;
    }

    /** New, or one of the list changed. @throws CoopException group, group_name, groups_many */
    public static function save(Business $business, ?string $id, string $name, ?int $day): CoopGroup
    {
        return DB::transaction(function () use ($business, $id, $name, $day) {
            Members::lock($business);
            $group = $id === null ? new CoopGroup : (self::find($business, $id) ?? throw new CoopException('group', [], 'name'));
            $same = self::query($business)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($id !== null, fn ($q) => $q->whereKeyNot($id))->first();

            if ($same !== null && ($id !== null || $same->archived_at === null)) {
                throw new CoopException('group_name', ['name' => $name], 'name');
            }

            // The name of a group that was put away: it comes back.
            $group = $same ?? $group;
            $id === null && $same === null && self::query($business)->count() >= (int) CoopSettings::get('groups_max') && throw new CoopException('groups_many', [], 'name');
            $group->forceFill(['business_id' => $business->getKey(), 'name' => $name, 'collect_day' => $day, 'archived_at' => null])->save();

            return $group;
        });
    }

    /** Not offered any more; who was in it is in no group now. */
    public static function archive(Business $business, CoopGroup $group): void
    {
        DB::transaction(function () use ($business, $group) {
            Members::lock($business);
            CoopMember::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('group_id', $group->getKey())->update(['group_id' => null]);
            $group->forceFill(['archived_at' => now()])->save();
        });
    }

    private static function query(Business $business): Builder
    {
        return CoopGroup::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }
}
