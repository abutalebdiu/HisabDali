<?php

namespace App\Modules\DiagPatients\Support;

use App\Modules\ChamberPatients\Models\ChamberPatient;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagReady\Support\Ready;
use App\Support\Access\Access;

/** M77.02 The bills on the page of a patient: day, number and where the papers are; the tests, and a link to the bill, only for who has bill.view. Added by hand (batch 45). */
final class PatientBills
{
    /** @return list<array{label: string, day: \Illuminate\Support\Carbon, papers: string, tests: ?list<string>, to: ?string}> */
    public static function of(ChamberPatient $patient): array
    {
        $see = Access::allows('health.diagnostic.bill.view');

        return DiagBill::query()->withoutGlobalScope('business')->where('business_id', $patient->business_id)->where('patient_id', $patient->getKey())->with('lines')->orderByDesc('day')->orderByDesc('number')->limit(50)->get()
            ->map(fn (DiagBill $bill) => [
                'label' => $bill->label(), 'day' => $bill->day, 'papers' => Ready::papers($bill),
                'tests' => $see ? $bill->lines->filter->isOn()->pluck('name')->values()->all() : null, 'to' => $see ? route('panel.diag_bills.show', $bill) : null,
            ])->all();
    }
}
