<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSVファイルのダウンロードを作る。
 */
class Csv
{
    /**
     * @param  list<string>  $header
     * @param  iterable<list<string|int|float|null>>  $rows
     */
    public static function download(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');

            // BOM（先頭の目印）。これがないと、Excelで開いたときに日本語が文字化けする。
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::safe(...), $row));
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * CSVインジェクション（数式インジェクション）の対策。
     *
     * Excelは、= + - @ で始まるセルを「数式」として実行してしまう。
     * 利用者が決められる文字列（ニックネームなど）がそういう文字で始まっていたら、
     * 先頭に ' を付けて、ただの文字として扱わせる。
     */
    public static function safe(string|int|float|null $value): string|int|float|null
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
