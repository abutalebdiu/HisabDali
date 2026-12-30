<?php

namespace App\Modules\MedGoods\Support;

use App\Models\Business;
use App\Modules\MedGoods\Models\MedDetail;
use App\Support\BanglaInput;

/**
 * M83.01 Many medicines at once out of pasted lines: cells copied from Excel
 * (tabs between them) or typed with commas, one medicine a line: brand,
 * generic, strength, form, company, pieces a strip, strips a box, price.
 * Nothing is saved here. Added by hand (batch 46).
 */
final class PastedLines
{
    public const COLUMNS = ['brand', 'generic', 'strength', 'form', 'company_name', 'strip_pieces', 'box_count', 'price'];

    private const MOST = ['brand' => 100, 'generic' => 200, 'strength' => 60, 'company_name' => 100];

    /** Short words people write for a form, beside its names in both languages. */
    private const FORMS = ['tab' => 'tablet', 'tabs' => 'tablet', 'tablets' => 'tablet', 'cap' => 'capsule', 'caps' => 'capsule', 'syp' => 'syrup', 'susp' => 'suspension', 'drop' => 'drops', 'inj' => 'injection', 'supp' => 'suppository', 'ointment' => 'cream', 'মলম' => 'cream', 'sachet' => 'powder'];

    /**
     * @param  string  $per  piece, strip or box: what the price is for (a line without that unit: a piece)
     * @return array{rows: list<array{no: int, line: string, state: string, error: string, data: array<string, mixed>}>, ok: int, there: int, wrong: int} state: ok, there (on the list, or twice here), wrong
     */
    public static function read(Business $b, string $text, string $per): array
    {
        $have = MedDetail::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->pluck('same_key')->flip()->all();
        $out = ['rows' => [], 'ok' => 0, 'there' => 0, 'wrong' => 0];

        foreach (self::lines($text) as $i => $line) {
            [$data, $error] = self::one($line, $per);
            // The first line of a sheet may hold the names of the columns.
            if ($i === 0 && $error !== '' && self::isHead($line)) {
                continue;
            }

            $key = $error === '' ? Medicines::sameKey($data) : '';
            $state = $error !== '' ? 'wrong' : (isset($have[$key]) ? 'there' : 'ok');
            $state === 'ok' && $have[$key] = true;
            $out['rows'][] = ['no' => $i + 1, 'line' => $line, 'state' => $state, 'error' => $error, 'data' => $data];
            $out[$state]++;
        }

        return $out;
    }

    /** @return list<string> */
    public static function lines(string $text): array
    {
        return array_values(array_filter(array_map(rtrim(...), preg_split('/\R/u', $text) ?: []), fn (string $l) => trim($l) !== ''));
    }

    /** @return array{0: array<string, mixed>, 1: string} the medicine and what is wrong with the line */
    private static function one(string $line, string $per): array
    {
        $cells = array_map(fn ($c) => trim((string) $c), str_contains($line, "\t") ? explode("\t", $line) : str_getcsv($line, ',', '"', ''));
        $v = array_combine(self::COLUMNS, array_slice(array_pad($cells, count(self::COLUMNS), ''), 0, count(self::COLUMNS)));
        $say = fn (string $key, array $values = []) => (string) __('med_goods.many.wrong.'.$key, $values);

        if ($v['brand'] === '') {
            return [$v, $say('brand')];
        }
        if (count(array_filter(array_slice($cells, count(self::COLUMNS)), filled(...))) > 0) {
            return [$v, $say('cells')];
        }

        foreach (self::MOST as $key => $most) {
            if (mb_strlen($v[$key]) > $most) {
                return [$v, $say('long', ['field' => __('med_goods.fields.'.$key)])];
            }
        }

        $form = null;

        if ($v['form'] !== '' && ($form = self::form($v['form'])) === null) {
            return [$v, $say('form', ['word' => $v['form']])];
        }

        foreach (['strip_pieces', 'box_count'] as $key) {
            $n = (string) BanglaInput::number($v[$key]);

            if ($n !== '' && (preg_match('/^\d{1,4}(\.0+)?$/', $n) !== 1 || (int) $n < 1 || (int) $n > (int) MedSettings::get('pack_max'))) {
                return [$v, $say('number', ['field' => __('med_goods.fields.'.$key)])];
            }
            // "1" in a sheet says that there is no strip.
            $v[$key] = (int) $n > 1 ? (int) $n : null;
        }

        $price = (string) BanglaInput::number(str_replace('৳', '', $v['price']));

        if ($price !== '' && (preg_match('/^\d{1,9}(\.\d{1,2})?0*$/', $price) !== 1 || (float) $price <= 0)) {
            return [$v, $say('price')];
        }

        $unit = $per === 'strip' && $v['strip_pieces'] === null || $per === 'box' && $v['box_count'] === null ? 'piece' : $per;
        unset($v['price']);

        return [['form' => $form, 'kind' => 'medicine', 'sale_unit' => 'piece', 'sell_'.$unit => $price === '' ? null : number_format((float) $price, 2, '.', '')] + $v, ''];
    }

    private static function form(string $word): ?string
    {
        $word = trim(MedWords::plain($word), '. ');

        foreach (MedDetail::FORMS as $form) {
            if (in_array($word, [$form, MedWords::plain(__('med_goods.options.form.'.$form, [], 'bn')), MedWords::plain(__('med_goods.options.form.'.$form, [], 'en'))], true)) {
                return $form;
            }
        }

        return self::FORMS[$word] ?? null;
    }

    private static function isHead(string $line): bool
    {
        return preg_match('/brand|generic|ব্র্যান্ড|জেনেরিক/iu', $line) === 1;
    }
}
