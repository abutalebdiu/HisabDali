<?php

namespace App\Modules\EduBatches\Support;

use App\Models\Business;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Support\Houses;

/** M74.01 What was taken and is owed for one batch, for who may see fees: the rows of EduFees\Support\Charges, summed up. Nothing is stored. Added by hand (batch 43). */
final class BatchDues
{
    /** @return array{asked: int, paid: int, owed: int, late: int, of: array<string, int>} paisa; of: student id => owed in this batch */
    public static function of(Business $b, EduBatch $batch): array
    {
        $out = ['asked' => 0, 'paid' => 0, 'owed' => 0, 'late' => 0, 'of' => []];
        $ids = EduEnrolment::query()->withoutGlobalScope('business')->where('group_id', $batch->group_id)->distinct()->pluck('student_id')->map(strval(...))->all();

        foreach ($ids === [] ? [] : Charges::state($b, Houses::COACHING, $ids) as $student => $state) {
            foreach ($state['rows'] as $r) {
                if ((string) $r['group_id'] !== (string) $batch->group_id) {
                    continue;
                }

                $out['asked'] += $r['asked'];
                $out['paid'] += $r['paid'];
                $out['owed'] += $r['owed'];
                $out['late'] += $r['late'] ? $r['owed'] : 0;
                $out['of'][$student] = ($out['of'][$student] ?? 0) + $r['owed'];
            }
        }

        return $out;
    }
}
