<?php

namespace Modules\Budgets;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * Reads what a bank gives: OFX, SWIFT MT940 or a table (CSV). Line by line, so a big file needs little memory.
 * It knows the words that banks write over their columns, and not the names of the banks.
 */
class Statement
{
    public ?string $account = null;

    public ?int $opening = null;

    public ?int $closing = null;

    /** @var array<string, list<string>> */
    private const WORDS = [
        'day' => ['date', 'transaction date', 'posting date', 'value date', 'datum', 'posted'], 'cents' => ['amount', 'transaction amount', 'bedrag', 'value'],
        'out' => ['debit', 'debits', 'money out', 'debit amount', 'withdrawal', 'withdrawals', 'paid out'], 'in' => ['credit', 'credits', 'money in', 'credit amount', 'deposit', 'deposits', 'paid in'],
        'balance' => ['balance', 'running balance', 'closing balance', 'saldo'], 'text' => ['description', 'reference', 'details', 'transaction description', 'statement description', 'narrative', 'beskrywing', 'memo', 'original description'],
        'fee' => ['fee', 'fees', 'service fee'],
    ];

    private function __construct(private readonly string $path, private readonly string $kind) {}

    public static function open(string $path): self
    {
        $head = (string) file_get_contents($path, length: 4000);
        $kind = match (true) {
            str_contains($head, '<OFX') || str_contains($head, 'OFXHEADER') => 'ofx',
            preg_match('/^:(20|25|60F):/m', $head) === 1 => 'mt940',
            str_starts_with($head, '%PDF') => throw new Wrong('This is a PDF. Ask the bank page for a CSV, OFX or MT940 file.'),
            str_starts_with($head, "PK\x03\x04") => throw new Wrong('This is an Excel file. Save it as CSV first.'),
            default => 'csv',
        };

        return new self($path, $kind);
    }

    /** @return \Generator<int, array{day: string, cents: int, text: string}> */
    public function lines(): \Generator
    {
        return match ($this->kind) {
            'ofx' => $this->ofx(), 'mt940' => $this->mt940(), default => $this->csv()
        };
    }

    /** @return \Generator<int, array{day: string, cents: int, text: string}> */
    private function ofx(): \Generator
    {
        $one = null;
        $inBalance = false;
        foreach ($this->tags() as [$tag, $value]) {
            if ($tag === 'STMTTRN') {
                $one = [];
            } elseif ($tag === '/STMTTRN' && $one !== null) {
                yield ['day' => $this->day(substr($one['DTPOSTED'] ?? '', 0, 8)), 'cents' => $this->cents($one['TRNAMT'] ?? ''), 'text' => $this->text([$one['NAME'] ?? '', $one['MEMO'] ?? '', $one['REFNUM'] ?? '', $one['CHECKNUM'] ?? ''])];
                $one = null;
            } elseif ($one !== null) {
                $one[$tag] = $value;
            } elseif ($tag === 'ACCTID') {
                $this->account ??= $value;
            } elseif ($tag === 'LEDGERBAL' || $tag === '/LEDGERBAL') {
                $inBalance = $tag === 'LEDGERBAL';
            } elseif ($tag === 'BALAMT' && $inBalance) {
                $this->closing = $this->cents($value);
            }
        }
    }

    /**
     * The old OFX does not close its tags, and the new one is XML. Both are a row of tags with a value.
     *
     * @return \Generator<int, array{string, string}>
     */
    private function tags(): \Generator
    {
        $file = $this->file();
        $rest = '';
        try {
            while (! feof($file)) {
                $rest .= fread($file, 65536);
                $cut = strrpos($rest, '<');
                if ($cut === false || $cut === 0) {
                    continue;
                }
                $now = substr($rest, 0, $cut);
                $rest = substr($rest, $cut);
                yield from $this->tagsOf($now);
            }
            yield from $this->tagsOf($rest);
        } finally {
            fclose($file);
        }
    }

    /** @return \Generator<int, array{string, string}> */
    private function tagsOf(string $text): \Generator
    {
        preg_match_all('/<(\/?[A-Z0-9.]+)>([^<]*)/i', $text, $all, PREG_SET_ORDER);
        foreach ($all as $one) {
            yield [strtoupper($one[1]), html_entity_decode(trim($this->utf8($one[2])), ENT_QUOTES | ENT_XML1)];
        }
    }

    /** @return \Generator<int, array{day: string, cents: int, text: string}> */
    private function mt940(): \Generator
    {
        $one = null;
        $tag = '';
        foreach ($this->rows() as $row) {
            if (preg_match('/^:(\d{2}[A-Z]?):(.*)$/', $row, $found) === 1) {
                [, $tag, $value] = $found;
                if (($tag === '61' || $tag === '62F') && $one !== null) {
                    yield [...$one, 'text' => $this->text([$one['text']])];
                    $one = null;
                }
                if ($tag === '25') {
                    $this->account ??= $value;
                } elseif (($tag === '60F' || $tag === '62F') && preg_match('/^([CD])\d{6}[A-Z]{3}([\d,]+)/', $value, $sum) === 1) {
                    $cents = ($sum[1] === 'C' ? 1 : -1) * $this->cents($sum[2]);
                    $tag === '60F' ? $this->opening ??= $cents : $this->closing = $cents;
                } elseif ($tag === '61' && preg_match('/^(\d{6})(\d{4})?(R?[CD])[A-Z]?([\d,]+)[A-Z][A-Z0-9]{3}([^\/]*)/', $value, $line) === 1) {
                    // RC is a credit that is taken back, and RD a debit that comes back.
                    $one = ['day' => $this->day('20'.$line[1]), 'cents' => (in_array($line[3], ['C', 'RD'], true) ? 1 : -1) * $this->cents($line[4]), 'text' => $line[5]];
                } elseif ($tag === '61') {
                    throw new Wrong('A line of this file cannot be read: '.substr($value, 0, 40));
                } elseif ($tag === '86' && $one !== null) {
                    $one['text'] .= ' '.$value;
                }
            } elseif ($tag === '86' && $one !== null && $row !== '-') {
                $one['text'] .= $row;
            }
        }
        if ($one !== null) {
            yield [...$one, 'text' => $this->text([$one['text']])];
        }
    }

    /** @return \Generator<int, array{day: string, cents: int, text: string}> */
    private function csv(): \Generator
    {
        $file = $this->file();
        $head = (string) fread($file, 4000);
        rewind($file);
        $marks = [';' => substr_count($head, ';'), ',' => substr_count($head, ','), "\t" => substr_count($head, "\t")];
        arsort($marks);
        $mark = (string) array_key_first($marks);
        $at = null;
        $first = $last = null;
        $seen = 0;
        try {
            while (($row = fgetcsv($file, null, $mark, '"', '')) !== false) {
                $row = array_map(fn (?string $one): string => trim($this->utf8((string) $one), " \t\xEF\xBB\xBF"), $row);
                if ($at === null) {
                    // Most banks write some lines about the account first.
                    if (preg_match('/\b\d{7,13}\b/', implode(' ', $row), $number) === 1) {
                        $this->account ??= $number[0];
                    }
                    $at = $this->columns($row);
                    if (++$seen > 40) {
                        break;
                    }

                    continue;
                }
                $day = $row[$at['day'][0]] ?? '';
                if ($day === '' || preg_match('/\d/', $day) !== 1) {
                    continue;
                }
                $cents = isset($at['cents']) ? $this->cents($row[$at['cents'][0]] ?? '') : $this->cents($row[$at['in'][0] ?? -1] ?? '') - abs($this->cents($row[$at['out'][0] ?? -1] ?? ''));
                if ($cents === 0) {
                    continue;
                }
                $one = ['day' => $this->day($day), 'cents' => $cents, 'text' => $this->text(array_map(fn (int $n): string => $row[$n] ?? '', $at['text'] ?? []))];
                if (isset($at['balance']) && ($row[$at['balance'][0]] ?? '') !== '') {
                    $sum = [$this->cents($row[$at['balance'][0]]), $cents, $one['day']];
                    $first ??= $sum;
                    $last = $sum;
                }
                yield $one;
            }
        } finally {
            fclose($file);
        }
        if ($at === null) {
            throw new Wrong('We do not find the columns. The first line of the table needs the words Date, Description and Amount.');
        }
        if ($first !== null && $last !== null) {
            // Some banks write the newest line first.
            [$old, $new] = $first[2] <= $last[2] ? [$first, $last] : [$last, $first];
            $this->opening = $old[0] - $old[1];
            $this->closing = $new[0];
        }
    }

    /**
     * @param  list<string>  $row
     * @return array<string, list<int>>|null
     */
    private function columns(array $row): ?array
    {
        $at = [];
        foreach ($row as $n => $name) {
            $name = strtolower((string) preg_replace('/\s*\(.*\)|[*:]/', '', $name));
            foreach (self::WORDS as $key => $words) {
                if (in_array($name, $words, true)) {
                    $at[$key][] = $n;
                }
            }
        }

        return isset($at['day']) && (isset($at['cents']) || isset($at['in'], $at['out'])) ? $at : null;
    }

    private function day(string $text): string
    {
        $text = trim($text);
        foreach (['!Ymd', '!Y-m-d', '!Y/m/d', '!d/m/Y', '!d-m-Y', '!d M Y', '!d F Y', '!d/m/y', '!d-M-Y', '!Y-m-d H:i:s'] as $form) {
            try {
                $day = Carbon::createFromFormat($form, $text);
            } catch (Throwable) {
                continue;
            }
            // 31/02 would quietly become a day in March.
            if ($day !== null && strcasecmp($day->format(ltrim($form, '!')), $text) === 0 && $day->year > 2000 && $day->lte(today()->addDays(7))) {
                return $day->toDateString();
            }
        }
        throw new Wrong("We cannot read this date: {$text}");
    }

    /** "R 1 234,50", "1,234.50", "-12.5", "(12.50)" or "12.50-" */
    private function cents(string $text): int
    {
        $minus = preg_match('/^\s*\(.*\)\s*$|-|\bDr?\b/i', $text) === 1;
        $clean = (string) preg_replace('/[^\d.,]/', '', $text);
        if ($clean === '') {
            return 0;
        }
        // The last point or comma with one or two numbers behind it starts the cents.
        if (preg_match('/^(.*)[.,](\d{1,2})$/', $clean, $part) === 1) {
            $cents = (int) preg_replace('/\D/', '', $part[1]) * 100 + (int) str_pad($part[2], 2, '0');
        } else {
            $cents = (int) preg_replace('/\D/', '', $clean) * 100;
        }

        return $minus ? -$cents : $cents;
    }

    /** @param list<string> $parts */
    private function text(array $parts): string
    {
        return mb_substr((string) preg_replace('/\s+/', ' ', trim(implode(' ', array_unique(array_filter($parts))))), 0, 300);
    }

    /** @return \Generator<int, string> */
    private function rows(): \Generator
    {
        $file = $this->file();
        try {
            while (($row = fgets($file)) !== false) {
                yield rtrim($this->utf8($row), "\r\n");
            }
        } finally {
            fclose($file);
        }
    }

    /** @return resource */
    private function file()
    {
        return fopen($this->path, 'r') ?: throw new Wrong('This file cannot be opened.');
    }

    private function utf8(string $text): string
    {
        return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }
}
