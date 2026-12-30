<?php

namespace App\Modules\QrCodes\Tests;

use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\CurrentBusiness;

/** What the QR tests share. Added by hand (batch 18). */
trait QrTestSetup
{
    private function switchOn(Business $business, bool $on = true): void
    {
        BusinessModule::query()->updateOrCreate(['business_id' => $business->id, 'module' => 'M35'], ['enabled' => $on]);
        // What M35 stands on comes along, as at /panel/modules (batch 49).
        $on && $this->partsOn($business, 'M33', 'M34');
        ModuleSwitch::flush();
    }

    private function makeAsset(Business $business, string $name = 'পাওয়ার টিলার', string $type = 'machine', array $fields = []): Asset
    {
        return AssetRegister::create($type, $fields + ['name' => $name, 'ownership' => 'own'], [], $business);
    }

    private function codeFor(Business $business, $record, ?string $userId = null): QrCode
    {
        return QrCodes::make($business, $record, $userId ?? (string) $business->owner_id);
    }

    /** A page as a stranger sees it: signed out, no business open. */
    private function asStranger(string $url, array $headers = [])
    {
        auth()->guard('web')->logout();
        CurrentBusiness::clear();
        $this->flushSession();

        return $this->get($url, $headers);
    }
}
