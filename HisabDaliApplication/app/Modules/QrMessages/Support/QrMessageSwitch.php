<?php

namespace App\Modules\QrMessages\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Models\QrShowSetting;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrPage;
use App\Modules\QrCodes\Support\QrSubjects;
use App\Modules\Vehicles\Support\Vehicles;

/**
 * M35.04 May people write from the page of this code, and about what? Only
 * reads: the owner's switches are written by QrCodes::messages() and
 * QrCodes::usualMessages(). A lot of crop has none: the sack is with a buyer
 * long ago. Added by hand (batch 23).
 */
final class QrMessageSwitch
{
    public const KINDS = [QrCode::BUSINESS, QrCode::ASSET];

    /** What can be written about; the last two only from a vehicle. */
    public const TOPICS = ['message', 'complaint', 'lost', 'road', 'lights'];

    private const VEHICLE_ONLY = ['road', 'lights'];

    /** These say all by themselves: words are welcome, not needed. */
    public const NO_WORDS = ['road', 'lights'];

    /** As the owner decided for every code of the kind. */
    public static function usual(string $businessId, string $kind): bool
    {
        $saved = in_array($kind, self::KINDS, true)
            ? QrShowSetting::withoutGlobalScope('business')->where('business_id', $businessId)->where('kind', $kind)->value('messages') : false;

        return (bool) ($saved ?? QrMessageSettings::get('start_on'));
    }

    /** The switch of this code: its own, else that of its kind. Whether the page itself is open is QrPage::why(). */
    public static function on(QrCode $code): bool
    {
        return (bool) QrMessageSettings::get('enabled') && in_array($code->kind, self::KINDS, true)
            && ($code->messages === null ? self::usual((string) $code->business_id, $code->kind) : (bool) $code->messages);
    }

    /** Can somebody write now? */
    public static function open(QrCode $code): bool
    {
        return self::on($code) && QrPage::why($code) === null;
    }

    /** Can the two of a talk that began still write? The owner's switch only stops new ones. */
    public static function goesOn(QrCode $code): bool
    {
        $business = Business::query()->find($code->business_id);

        return (bool) QrMessageSettings::get('enabled') && $business?->status === 'active' && QrCodes::moduleOn($business) && ! $code->isStopped();
    }

    /** @return list<string> */
    public static function topics(QrCode $code): array
    {
        return self::isVehicle($code) ? self::TOPICS : array_values(array_diff(self::TOPICS, self::VEHICLE_ONLY));
    }

    public static function isVehicle(QrCode $code): bool
    {
        $record = $code->kind === QrCode::ASSET ? QrSubjects::of($code) : null;

        return $record instanceof Asset && $record->asset_type === Vehicles::TYPE;
    }
}
