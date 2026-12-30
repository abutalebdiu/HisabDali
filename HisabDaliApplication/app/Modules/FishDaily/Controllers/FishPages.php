<?php

namespace App\Modules\FishDaily\Controllers;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FishDaily\Support\FarmChoices;
use App\Modules\FishDaily\Support\FishDailyException;
use App\Modules\FishDaily\Support\FishDailySettings;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\Livestock\Support\StockPick;
use App\Modules\Lots\Support\LotException;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/** M85.03 What the daily pages of a fish farm share: a refusal goes back to its field; stock, money and people to choose from. Added by hand (batch 47). */
trait FishPages
{
    /** @param array<string, string> $fields field of the engine => field of this form */
    private function doing(Closure $do, array $fields = []): RedirectResponse
    {
        try {
            return $do();
        } catch (FishDailyException|LivestockException $e) {
            return back()->withInput()->withErrors([$fields[$e->field] ?? $e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (LotException $e) {
            return back()->withInput()->with('error', $e->userMessage());
        } catch (OperationException $e) {
            return back()->withInput()->with('error', $e->text());
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', Vouchers::message($e) ?? throw $e);
        }
    }

    private function business(): Business
    {
        return CurrentBusiness::get();
    }

    /** What of the own stock, money and people a form may offer to this person. @return array{items: array<string, string>, stores: array<string, string>, payments: array<string, string>, payment: ?string, parties: array<string, string>, buys: bool} */
    private function choicesFor(Business $business, bool $writes = true): array
    {
        $buys = $writes && Access::allows('agri.livestock.money.create');
        $items = $writes ? StockPick::items($business) : [];
        $pays = $buys ? MoneyAccounts::options() : [];

        return [
            'items' => $items, 'stores' => $items === [] ? [] : Stores::options($business, false), 'payments' => $pays, 'payment' => $pays === [] ? null : (string) (Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays)), 'buys' => $buys,
            'parties' => $buys ? Party::query()->pickable()->orderBy('name')->limit(500)->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => (string) $name])->all() : [],
        ];
    }

    /** Names written before for these kinds of record, the latest first. @param list<string> $kinds @return list<string> */
    private function names(Business $business, array $kinds): array
    {
        return DB::table('livestock_records')->where('business_id', $business->getKey())->whereNull('cancelled_at')->whereIn('kind', $kinds)->whereRaw("coalesce(details->>'name', '') <> ''")->groupByRaw("details->>'name'")->orderByRaw('max(created_at) desc')->limit((int) FishDailySettings::get('names_max'))->selectRaw("details->>'name' as name")->pluck('name')->all();
    }

    /** Kilos in a bag: as typed on this form, else as he said before. */
    private function bag(Business $business, mixed $typed): ?float
    {
        return blank($typed) ? FarmChoices::of($business)['bag_kg'] : (float) $typed;
    }

    /** What he typed is kept the first time, later only from who may change the farm. After the records: the ponds are locked before the business. */
    private function keepBag(Business $business, mixed $typed): void
    {
        $kept = FarmChoices::of($business)['bag_kg'];
        blank($typed) || (float) $typed === $kept || ($kept !== null && ! Access::allows('agri.livestock.unit.manage')) || FarmChoices::save($business, ['bag_kg' => $typed]);
    }
}
