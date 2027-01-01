<?php

namespace Modules\Farmers;

use App\Platform\People\Area;
use App\Platform\People\Phone;
use Illuminate\Support\Facades\Storage;

/** Reads a list from a spreadsheet, saved as CSV, and says in plain words what is wrong in which row. */
class ListReader
{
    public const MOST = 20_000;

    /** The first row names the columns. People write them in many ways. */
    private const COLUMNS = [
        'name' => ['name', 'farmer', 'full name', 'farmer name', 'name and surname', 'igama'],
        'phone' => ['phone', 'cell', 'cellphone', 'phone number', 'cell number', 'mobile'],
        'id_number' => ['id', 'id number', 'id no', 'identity number'],
        'ward' => ['ward', 'ward name', 'ward number'],
    ];

    /**
     * @return array{error: string|null, rows: int, good: list<array{name: string, phone: string|null, id_number: string|null, ward: string}>, problems: list<array{row: int, name: string, problem: string}>}
     */
    public function read(string $path, Area $area): array
    {
        $text = (string) Storage::get($path);
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $text = (string) preg_replace('/^\xEF\xBB\xBF/', '', $text);
        $first = strtok($text, "\n") ?: '';
        $comma = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return $this->wrong('This file cannot be opened.');
        }
        fwrite($stream, $text);
        rewind($stream);

        $head = array_map(fn ($cell) => mb_strtolower(trim((string) $cell)), fgetcsv($stream, null, $comma, '"', '') ?: []);
        $at = [];
        foreach (self::COLUMNS as $field => $names) {
            foreach ($head as $place => $cell) {
                if (in_array($cell, $names, true)) {
                    $at[$field] ??= $place;
                }
            }
        }
        if (! isset($at['name'])) {
            return $this->wrong('The first row must have a column called "name".');
        }
        $wards = [];
        foreach (Area::where('path', 'like', $area->path.'%')->where('level', 'ward')->whereNull('closed_at')->get() as $ward) {
            $wards[$this->plain($ward->name)][] = $ward->id;
        }
        if (! isset($at['ward']) && $area->level !== 'ward') {
            return $this->wrong('The list needs a column called "ward", or choose one ward for the whole list.');
        }

        $good = $problems = $seen = [];
        $row = 1;
        $rows = 0;
        while (($cells = fgetcsv($stream, null, $comma, '"', '')) !== false) {
            $row++;
            $cell = fn (string $field) => trim((string) ($cells[$at[$field] ?? -1] ?? ''));
            if (implode('', array_map('strval', $cells)) === '') {
                continue;
            }
            if (++$rows > self::MOST) {
                return $this->wrong('This list is longer than '.number_format(self::MOST).' rows. Cut it into smaller lists.');
            }
            $name = (string) preg_replace('/\s+/u', ' ', $cell('name'));
            $phone = $cell('phone') === '' ? null : Phone::clean($this->lostZero($cell('phone')));
            $id = $cell('id_number') === '' ? null : IdNumber::clean($cell('id_number'));
            $ward = isset($at['ward']) ? ($wards[$this->plain($cell('ward'))] ?? []) : [$area->id];
            $problem = match (true) {
                $name === '' => 'The name is missing.',
                mb_strlen($name) > 120 => 'The name is too long.',
                $cell('phone') !== '' && $phone === null => "\"{$cell('phone')}\" is not a phone number.",
                $cell('id_number') !== '' && $id === null => 'The ID number has a mistake.',
                $ward === [] => $cell('ward') === '' ? 'The ward is missing.' : "There is no ward \"{$cell('ward')}\" in {$area->name}.",
                count($ward) > 1 => "There is more than one \"{$cell('ward')}\" in {$area->name}. Choose a smaller area.",
                isset($seen[$key = $id ?? mb_strtolower($name).'|'.$phone.'|'.$ward[0]]) => "The same as row {$seen[$key]}.",
                default => null,
            };
            if ($problem !== null) {
                $problems[] = ['row' => $row, 'name' => mb_substr($name, 0, 60), 'problem' => $problem];

                continue;
            }
            $seen[$key] = $row;
            $good[] = ['name' => $name, 'phone' => $phone, 'id_number' => $id, 'ward' => $ward[0]];
        }

        return ['error' => $rows === 0 ? 'There are no farmers in this list.' : null, 'rows' => $rows, 'good' => $good, 'problems' => $problems];
    }

    /** A spreadsheet takes the first 0 away from 0821234567. */
    private function lostZero(string $phone): string
    {
        $digits = (string) preg_replace('/\D/', '', $phone);

        return strlen($digits) === 9 && ! str_starts_with($digits, '0') ? '0'.$digits : $phone;
    }

    /** "ward 12", "Ward-12" and "12" are the same ward. */
    private function plain(string $name): string
    {
        $plain = (string) preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($name));

        return (string) preg_replace('/^ward(?=\d)/', '', $plain);
    }

    /** @return array{error: string, rows: int, good: list<never>, problems: list<never>} */
    private function wrong(string $error): array
    {
        return ['error' => $error, 'rows' => 0, 'good' => [], 'problems' => []];
    }
}
