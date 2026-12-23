<?php

namespace App\Modules\TravelPackages\Support;

use App\Models\Business;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Models\TravelPackage;
use App\Modules\TravelPackages\Models\TravelPrice;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/** M44.01 The only writer of travel_packages, and the text of a group to put on Facebook or WhatsApp. Added by hand (batch 27). */
final class Packages
{
    /** @param array<string, mixed> $data the fillable fields */
    public static function save(Business $business, ?TravelPackage $package, array $data, string $userId): TravelPackage
    {
        return DB::transaction(function () use ($business, $package, $data, $userId) {
            $row = $package === null ? (new TravelPackage)->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId])
                : TravelPackage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($package->getKey())->lockForUpdate()->firstOrFail();
            $fresh = ! $row->exists;
            $row->fill($data + ['sort' => 0])->save();
            $changes = $fresh ? [] : Audit::diff($row);

            if ($fresh || $changes !== []) {
                Audit::record('service.travel.package.'.($fresh ? 'created' : 'updated'), $row, summary: __('travel_packages.audit.'.($fresh ? 'created' : 'updated'), ['name' => $row->name], 'bn'), changes: $changes, business: $business);
            }

            return $row;
        });
    }

    /** Only a package without a group goes; one that was used is taken out of use instead. @throws TravelException has_groups */
    public static function delete(TravelPackage $package): void
    {
        DB::transaction(function () use ($package) {
            Business::query()->whereKey($package->business_id)->lockForUpdate()->first();

            if (TravelGroup::query()->withoutGlobalScope('business')->where('package_id', $package->getKey())->exists()) {
                throw new TravelException('has_groups', ['name' => $package->name]);
            }

            Audit::record('service.travel.package.deleted', $package, summary: __('travel_packages.audit.deleted', ['name' => $package->name], 'bn'), business: (string) $package->business_id);
            $package->delete();
        });
    }

    /**
     * What a package needs in the way of papers when nobody said: hajj and umrah a vaccine certificate too.
     *
     * @return array{needs_passport: bool, needs_visa: bool, needs_vaccine: bool}
     */
    public static function usualPapers(string $kind): array
    {
        return ['needs_passport' => $kind !== 'other', 'needs_visa' => in_array($kind, ['hajj', 'umrah'], true), 'needs_vaccine' => in_array($kind, ['hajj', 'umrah'], true)];
    }

    /** A plain text about a group, to copy: name, days, what is in it, prices, whom to call. No promise, no seats left. */
    public static function shareText(Business $business, TravelGroup $group): string
    {
        $package = $group->package;
        $layout = PrintLayout::for($business, 'invoice');
        $list = fn (string $field) => implode("\n", array_map(fn (string $l) => '- '.$l, $package->lines($field)));
        $licences = array_filter(array_map(fn (string $k) => TravelSettings::licenceText($business, $k), TravelSettings::neededFor($package->kind)));

        return implode("\n\n", array_filter([
            $package->kindLabel().': '.$group->name."\n".$group->daysText().' ('.self::lengthText($package).')'.($package->places ? "\n".$package->places : ''),
            $group->prices->where('active', true)->map(fn (TravelPrice $p) => $p->label().': '.$p->priceText())->implode("\n"),
            $package->includes ? __('travel_packages.fields.includes').":\n".$list('includes') : null,
            $package->excludes ? __('travel_packages.fields.excludes').":\n".$list('excludes') : null,
            ($gather = \App\Modules\TravelReminders\Support\Gather::text($group)) === null ? null : __('travel_reminders.gather').': '.$gather,
            $group->book_until ? __('travel_packages.paper.book_until', ['date' => Display::date($group->book_until)]) : null,
            implode("\n", array_filter([$layout['business_name'], $layout['phone'] === '' ? null : __('travel_packages.paper.phone', ['number' => Display::digits($layout['phone'])]), ...$licences])),
        ]));
    }

    /** "১৪ দিন ১৩ রাত". */
    public static function lengthText(TravelPackage $package): string
    {
        return (string) __('travel_packages.length'.($package->nights === null ? '_days' : ''), ['days' => Display::number($package->days), 'nights' => Display::number((int) $package->nights)]);
    }
}
