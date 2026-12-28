<?php

namespace App\Modules\SchoolOrders\Support;

use App\Models\Business;
use App\Modules\SchoolOrders\Models\BookList;
use App\Modules\SchoolOrders\Models\BookListLine;
use App\Modules\SchoolOrders\Models\School;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M66.03 The only writer of book lists: the goods of a class with how many for
 * one pupil, one list for a class, year and section of a school. The shop
 * writes it, or copies last year's or another class's; nothing is proposed.
 * An order keeps its own goods: changing a list later changes no order.
 * Added by hand (batch 39).
 */
final class BookLists
{
    /** @return Builder<BookList> */
    public static function query(Business $b): Builder
    {
        return BookList::query()->withoutGlobalScope('business')->where('book_lists.business_id', $b->getKey());
    }

    /** One, or 404. */
    public static function find(Business $b, string $id): BookList
    {
        Str::isUuid($id) || abort(404);

        return self::query($b)->with(['school.party', 'lines.item.baseUnit'])->find($id) ?? abort(404);
    }

    /**
     * $data: school_id (new ones), class_key, year, section, note, lines (list of item_id, qty for one pupil).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SchoolException school, closed, list_taken, goods, no_lines
     */
    public static function save(Business $b, ?BookList $list, array $data, ?string $userId): BookList
    {
        return DB::transaction(function () use ($b, $list, $data, $userId) {
            // The school first: two people writing one list wait for each other.
            $school = Schools::lock($b, (string) ($list?->school_id ?? $data['school_id'] ?? ''));
            $new = $list === null;
            $new && ! $school->isOpen() && throw new SchoolException('closed', ['name' => $school->label()], 'school_id');
            $row = $new ? new BookList : self::query($b)->lockForUpdate()->findOrFail($list->getKey());
            $section = trim((string) ($data['section'] ?? '')) ?: null;
            self::query($b)->where('school_id', $school->getKey())->where('class_key', $data['class_key'])->where('year', (int) $data['year'])->whereRaw("lower(coalesce(section, '')) = ?", [mb_strtolower((string) $section)])->when(! $new, fn ($q) => $q->whereKeyNot($row->getKey()))->exists()
                && throw new SchoolException('list_taken', ['class' => BookList::className($data['class_key'], $section), 'year' => Display::digits((string) $data['year'])], 'class_key');

            $row->forceFill(['class_key' => $data['class_key'], 'year' => (int) $data['year'], 'section' => $section, 'note' => ($data['note'] ?? null) ?: null] + ($new ? ['business_id' => $b->getKey(), 'school_id' => $school->getKey(), 'created_by' => $userId] : []))->save();
            $row->setRelation('school', $school);
            $n = self::lines($b, $row, (array) $data['lines']);
            Audit::record('commerce.book_shop.book_list.'.($new ? 'created' : 'updated'), $row, summary: (string) __('school_orders.audit.list_'.($new ? 'created' : 'updated'), ['class' => $row->name('bn'), 'year' => $row->year, 'name' => $school->label()], 'bn'), meta: ['lines' => $n], business: $b);

            return $row;
        });
    }

    /** A list written by mistake; orders made from it keep their goods. */
    public static function remove(Business $b, BookList $list): void
    {
        DB::transaction(function () use ($b, $list) {
            $list->delete();
            Audit::record('commerce.book_shop.book_list.deleted', $list, summary: (string) __('school_orders.audit.list_deleted', ['class' => $list->name('bn'), 'year' => $list->year, 'name' => $list->school->label()], 'bn'), business: $b);
        });
    }

    /** Lists of a school, this year's first, class by class. @return \Illuminate\Support\Collection<int, BookList> */
    public static function of(School $school, ?int $year = null)
    {
        return $school->lists()->when($year, fn ($q) => $q->where('year', $year))->withCount('lines')->get()->sortBy(fn (BookList $l) => [-$l->year, array_search($l->class_key, BookList::CLASSES, true), (string) $l->section])->values();
    }

    /** @param list<array{item_id: string, qty: string}> $lines @throws SchoolException goods, no_lines */
    private static function lines(Business $b, BookList $list, array $lines): int
    {
        $items = Goods::items($b, array_column($lines, 'item_id'));
        BookListLine::query()->withoutGlobalScope('business')->where('book_list_id', $list->getKey())->delete();
        $rows = [];

        foreach (array_values($lines) as $line) {
            $item = $items->get($line['item_id']) ?? throw new SchoolException('goods', [], 'lines');
            // A good written twice is one line.
            $rows[$line['item_id']] = ['item' => $item, 'qty' => Num::format(Num::parse($rows[$line['item_id']]['qty'] ?? '0', Num::QTY) + Num::parse((string) $line['qty'], Num::QTY), 3)];
        }

        $rows === [] && throw new SchoolException('no_lines', [], 'lines');
        $no = 0;

        foreach ($rows as $id => $r) {
            (new BookListLine)->forceFill(['business_id' => $b->getKey(), 'book_list_id' => $list->getKey(), 'line_no' => ++$no, 'item_id' => $id, 'unit_id' => $r['item']->base_unit_id, 'qty' => $r['qty']])->save();
        }

        return $no;
    }
}
