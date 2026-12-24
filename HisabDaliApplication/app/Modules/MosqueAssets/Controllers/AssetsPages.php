<?php

namespace App\Modules\MosqueAssets\Controllers;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\MosqueAssets\Support\AssetsException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Closure;

/** What the pages of M48.07 share. Added by hand (batch 30). */
trait AssetsPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** Back with the words of a refusal. @param Closure(): mixed $do */
    private function doing(Closure $do, string $back): mixed
    {
        try {
            return $do();
        } catch (AssetsException|AssetRuleException|PostingException|VoucherException $e) {
            [$field, $words] = match (true) {
                $e instanceof AssetsException => [$e->field, $e->userMessage()],
                $e instanceof AssetRuleException => ['form', $e->getMessage()],
                default => ['form', (string) Vouchers::message($e)],
            };

            return redirect()->to($back)->withInput()->withErrors([$field => $words]);
        }
    }

    /** Animals have their own pages (M30). */
    private static function ofMosque(Asset $asset): Asset
    {
        abort_if(in_array($asset->asset_type, ['animal', 'animal_group'], true), 404);

        return $asset;
    }
}
