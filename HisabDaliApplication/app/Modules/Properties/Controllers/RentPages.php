<?php

namespace App\Modules\Properties\Controllers;

use App\Models\Business;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Parties\Support\PartyRoleException;
use App\Modules\Properties\Support\RentException;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What the pages of a landlord (M55) share. Added by hand (batch 33). */
trait RentPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** Back with the words of a refusal; session "ask" says which yes the form has to ask for. @param Closure(): RedirectResponse $do @param list<string> $secret fields that never go into the session */
    private function doing(Closure $do, string $back, array $secret = []): RedirectResponse
    {
        try {
            return $do();
        } catch (RentException $e) {
            // Whose number it is, only for whoever may see the people of M10.
            $words = $e->reason === 'mobile_other' && ! Access::allows('core.party.party.view') ? (string) __('rent_tenants.errors.mobile_hidden') : $e->userMessage();

            return redirect()->to($back)->withInput(request()->except($secret))->withErrors([$e->field => $words])->with('ask', ['mobile_other' => 'same', 'same_name' => 'again'][$e->reason] ?? null);
        } catch (AssetRuleException|PartyRoleException|FlatException $e) {
            return redirect()->to($back)->withInput(request()->except($secret))->withErrors(['form' => $e instanceof FlatException ? $e->userMessage() : $e->getMessage()]);
        }
    }

    /** Words of a search. */
    private static function words(Request $request, string $key = 'q'): string
    {
        return mb_substr(trim(is_string($request->query($key)) ? $request->query($key) : ''), 0, 60);
    }

    /** @return array{unit: bool, unit_manage: bool, tenant: bool, tenant_manage: bool, papers: bool, excel: bool} */
    private static function may(): array
    {
        return ['unit' => Access::allows('home.rent.unit.view'), 'unit_manage' => Access::allows('home.rent.unit.manage'), 'tenant' => Access::allows('home.rent.tenant.view'), 'tenant_manage' => Access::allows('home.rent.tenant.manage'),
            'papers' => Access::allows('home.rent.tenant.view') && Access::allows('home.rent.tenant.papers'), 'excel' => Access::allows('core.report.report.export')];
    }
}
