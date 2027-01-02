<?php

namespace Modules\Approvals;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One sentence between the auditor and the person who answers. It stays as it was said.
 *
 * @property string $id
 * @property string $point_id
 * @property string $what
 * @property string $words
 * @property string|null $file_path
 * @property string|null $file_name
 * @property string $by_id
 * @property string $by_name
 * @property Carbon $created_at
 */
class Said extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'audit_words';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'what' => $this->what, 'words' => $this->words, 'file' => $this->file_name, 'by' => $this->by_name, 'at' => $this->created_at->toIso8601String()];
    }
}
