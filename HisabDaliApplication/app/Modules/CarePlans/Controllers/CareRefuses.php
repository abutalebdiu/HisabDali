<?php

namespace App\Modules\CarePlans\Controllers;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CarePlans\Support\CareException;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\Livestock\Controllers\RecordController;
use App\Modules\Livestock\Controllers\Refuses;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Requests\RecordRequest;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\StockPick;
use App\Modules\Livestock\Support\Units;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;

/**
 * M57.03, M58.04 What the pages of vaccines, feed and treatment share: who it
 * is for, where it came from, and going back to the form with the words of a
 * refusal. Added by hand (batch 35).
 */
trait CareRefuses
{
    use Refuses { doing as private doingRecords; }

    /** @param Closure(): RedirectResponse $do */
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $this->doingRecords($do);
        } catch (CareException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage()]);
        }
    }

    /** What the partial of the cost needs (care_plans::partials.cost). @return array<string, mixed> */
    private function costOptions(Business $business): array
    {
        $sources = RecordRequest::sources();
        $pays = in_array('bought', $sources, true) ? MoneyAccounts::options() : [];

        return [
            'sources' => $sources, 'items' => in_array('stock', $sources, true) ? StockPick::items($business) : [], 'stores' => in_array('stock', $sources, true) ? Stores::options($business, false) : [],
            'payments' => $pays, 'payment' => $pays === [] ? null : (Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays)), 'parties' => $pays === [] ? [] : $this->parties(),
        ];
    }

    /**
     * Running flocks and living animals of this farm that a vaccine may be
     * written for: birds with M57 (and M30), cows with M58 (and M30).
     *
     * @return array{flocks: array<string, string>, animals: Collection<int, LivestockUnit>}
     */
    private function herd(Business $business): array
    {
        $flocks = ModuleSwitch::on($business, 'M57') || ModuleSwitch::on($business, 'M30') ? Flocks::running($business)->mapWithKeys(fn (LivestockBatch $b) => ['b-'.$b->getKey() => Flocks::name($b)])->all() : [];

        return ['flocks' => $flocks, 'animals' => ModuleSwitch::on($business, 'M58') || ModuleSwitch::on($business, 'M59') ? Cows::all($business) : collect()];
    }

    /** @return array{0: LivestockUnit, 1: ?LivestockBatch}|null the flock or the one animal behind "b-<id>" or "u-<id>" */
    private function one(Business $business, mixed $key): ?array
    {
        $of = Units::resolve($business, is_string($key) ? $key : null);

        return $of === null || ($of[1] === null && ! $of[0]->isAnimal()) ? null : $of;
    }

    /** Living animals by their ids; one that is not of this farm or gone is 404. @param list<string> $ids @return Collection<int, LivestockUnit> */
    private function animals(Business $business, array $ids): Collection
    {
        $all = Cows::all($business)->keyBy(fn (LivestockUnit $u) => (string) $u->getKey());

        return collect($ids)->unique()->values()->map(fn (string $id) => $all[$id] ?? throw new CareException('gone', [], 'units'));
    }

    /** What was written may be taken back by this person; money and stock only with the right to reverse an expense. */
    private function mayTakeBack(?LivestockRecord $record): bool
    {
        return $record !== null && ! $record->isCancelled() && Access::allows('agri.livestock.record.cancel') && ($record->voucher_id === null || Access::allows(RecordController::REVERSE_KEY)) && $record->detail('owner') === null && ($record->batch === null || $record->batch->isRunning());
    }

    /** Take a record back (with all of its group); the caller sends him on. */
    private function takeBack(LivestockRecord $record, string $reason, string $userId, Closure $then): RedirectResponse
    {
        if ($record->voucher_id !== null && ($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        abort_unless($record->voucher_id === null || Access::allows(RecordController::REVERSE_KEY), 403);

        return $this->doing(function () use ($record, $reason, $userId, $then) {
            Records::cancel($record, $reason, $userId);

            return $then();
        });
    }
}
