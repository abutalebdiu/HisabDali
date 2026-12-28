<?php

namespace App\Modules\BookGoods\Requests;

use App\Modules\BookGoods\Models\BookGood;
use App\Modules\BookGoods\Support\BookShelf;
use App\Modules\BookGoods\Support\Isbn;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/** M66.01 The fields a shop of books adds to an item, the same on all its forms. Added by hand (batch 39). */
trait BookRules
{
    private const BOOK_NUMBERS = ['year', 'printed', 'off_percent'];

    private const BOOK_TEXTS = ['author', 'publisher', 'subject', 'edition'];

    protected function cleanBook(): void
    {
        $this->merge(['isbn' => Isbn::clean($this->input('isbn')) ?: null, 'keep_isbn' => $this->boolean('keep_isbn')]);
    }

    /** @return array<string, mixed> */
    protected function bookRules(): array
    {
        return [
            'kind' => ['required', ...FieldRules::oneOf(BookGood::KINDS)],
            'author' => ['nullable', ...FieldRules::shortText(120)],
            'publisher' => ['nullable', ...FieldRules::shortText(100)],
            'class_key' => ['nullable', ...FieldRules::oneOf(BookGood::CLASSES)],
            'subject' => ['nullable', ...FieldRules::shortText(80)],
            'edition' => ['nullable', ...FieldRules::shortText(40)],
            'year' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'isbn' => ['nullable', 'string', 'regex:/^[\dX]{6,20}$/D'],
            'keep_isbn' => ['boolean'],
            'printed' => ['nullable', ...FieldRules::moneyOrZero()],
            'off_percent' => ['nullable', ...FieldRules::percent()],
        ];
    }

    /** @return array<string, mixed> as BookShelf takes it */
    public function good(): array
    {
        $v = $this->validated();
        $good = ['printed_paisa' => $this->printed() ?: null, 'year' => (int) ($v['year'] ?? 0) ?: null, 'isbn_odd' => (bool) $v['keep_isbn']] + array_intersect_key($v, array_flip(BookShelf::FIELDS)) + ['isbn' => null];

        // A pen has no author and no edition, whatever was typed before the kind was changed.
        return in_array($v['kind'], BookGood::BOOKS, true) ? $good : array_replace($good, ['author' => null, 'class_key' => null, 'subject' => null, 'edition' => null, 'year' => null, 'isbn' => null]);
    }

    /** The selling price: as typed, else the printed price less the percent; null when neither was told. $alone: the printed price itself when no percent was. */
    public function sell(bool $alone = false): ?string
    {
        $v = $this->validated();

        if (filled($v['sell_price'] ?? null)) {
            return (string) $v['sell_price'];
        }

        return $this->printed() > 0 && ($alone || filled($v['off_percent'] ?? null)) ? Num::taka(Num::mulDiv($this->printed(), 10000 - Num::parse((string) (($v['off_percent'] ?? null) ?: '0'), 2), 10000)) : null;
    }

    private function printed(): int
    {
        return Num::parse((string) (($this->validated()['printed'] ?? null) ?: '0'), 2);
    }

    /** @return array<string, string> */
    protected function bookWords(): array
    {
        return array_map(strval(...), (array) __('book_goods.fields'));
    }

    /** @return array<string, string> */
    protected function bookMessages(): array
    {
        return ['isbn.regex' => (string) __('book_goods.errors.isbn_shape')];
    }
}
