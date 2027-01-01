<?php

namespace Modules\Farmers;

use App\Platform\People\Access;
use App\Platform\People\Area;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/** Adds the good rows in the background. When it stops halfway and starts again, nobody is added twice. */
class RunImport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 3;

    public function __construct(private readonly string $import) {}

    public function handle(ListReader $reader, Farmers $farmers, Access $access): void
    {
        $import = Import::with(['area', 'person'])->findOrFail($this->import);
        if ($import->status === 'done' || $import->path === null) {
            return;
        }
        // The person may have lost the role while the list was waiting.
        if ($import->person->blocked_at !== null || ! $access->may($import->person, 'farmers.write', $import->area)) {
            $import->update(['status' => 'done', 'problems' => [['row' => 0, 'name' => '', 'problem' => 'The person who sent this list may no longer add farmers here.']]]);
            Storage::delete($import->path);

            return;
        }
        $path = $import->path;
        $wards = [];
        $added = $doubles = 0;
        foreach ($reader->read($import->path, $import->area)['good'] as $number => $row) {
            $ward = $wards[$row['ward']] ??= Area::findOrFail($row['ward']);
            if ($this->isHere($row)) {
                $doubles++;

                continue;
            }
            try {
                $farmers->add($import->person, $ward, ['name' => $row['name'], 'phone' => $row['phone'], 'id_number' => $row['id_number']]);
                $added++;
            } catch (UniqueConstraintViolationException) {
                $doubles++;
            }
            if ($number % 50 === 49) {
                $import->update(['added' => $added, 'doubles' => $doubles]);
            }
        }
        $import->update(['status' => 'done', 'added' => $added, 'doubles' => $doubles, 'path' => null]);
        Storage::delete($path);
    }

    /** @param array{name: string, phone: string|null, id_number: string|null, ward: string} $row */
    private function isHere(array $row): bool
    {
        $query = Farmer::query()->whereNull('merged_into');

        return $row['id_number'] !== null && (clone $query)->where('id_hash', IdNumber::hash($row['id_number']))->exists()
            || $query->where('area_id', $row['ward'])->whereRaw('lower(name) = lower(?)', [$row['name']])
                ->where(fn ($q) => $row['phone'] === null ? $q->whereNull('phone') : $q->where('phone', $row['phone']))->exists();
    }
}
