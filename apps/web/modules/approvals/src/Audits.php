<?php

namespace Modules\Approvals;

use App\Models\User;
use App\Platform\Field\ProofParts;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** What the auditor does. It asks, looks and writes, and it never changes the work of others. */
class Audits
{
    public function __construct(private readonly History $history, private readonly ProofParts $proofs, private readonly Access $access) {}

    /** @param array{name: string, from: string, to: string} $data */
    public function open(User $by, Area $area, array $data): Audit
    {
        return DB::transaction(function () use ($by, $area, $data): Audit {
            $audit = Audit::create(['name' => trim($data['name']), 'area_id' => $area->id, 'area_path' => $area->path, 'from_on' => $data['from'], 'to_on' => $data['to'], 'by_id' => $by->id, 'by_name' => $by->name]);
            $this->history->record('audit.opened', 'audit', $audit->id, $audit->name, after: ['area' => $area->name, 'from' => $data['from'], 'to' => $data['to']], actor: $by);

            return $audit;
        });
    }

    public function sample(User $by, Audit $audit, string $kind, int $wanted): Sample
    {
        $this->mustBeOpen($audit);
        if ($this->proofs->find($kind) === null) {
            throw new Wrong('Choose a picture.');
        }
        $sample = DB::transaction(function () use ($by, $audit, $kind, $wanted): Sample {
            $sample = $audit->samples()->create(['kind' => $kind, 'wanted' => $wanted, 'seed' => bin2hex(random_bytes(8)), 'by_name' => $by->name]);
            $this->history->record('audit.sample', 'audit', $audit->id, $audit->name, after: ['what' => $kind, 'how many' => $wanted, 'seed' => $sample->seed], actor: $by);

            return $sample;
        });
        PickSample::dispatch($sample->id);

        return $sample;
    }

    public function mark(User $by, Item $item, bool $ok, ?string $note): void
    {
        $this->mustBeOpen($item->sample->audit);
        DB::transaction(function () use ($by, $item, $ok, $note): void {
            $before = $item->ok;
            $item->update(['ok' => $ok, 'note' => $note, 'by_name' => $by->name, 'seen_at' => now()]);
            $this->history->record('audit.looked', 'audit', $item->sample->audit_id, $item->label, $before === null ? null : ['right' => $before], ['right' => $ok, 'note' => $note], actor: $by);
        });
    }

    /** @param array{what: string, weight: int, title: string, words: string, due: string, kind?: string|null, about?: string|null} $data */
    public function point(User $by, ?Audit $audit, User $to, array $data): Point
    {
        $audit === null || $this->mustBeOpen($audit);
        if ($to->is($by) || $to->blocked_at !== null || ! $this->works($to)) {
            throw new Wrong('Choose somebody who works here.');
        }
        $label = isset($data['kind'], $data['about']) ? ($this->proofs->find($data['kind'])?->trail($data['about'])['title'] ?? null) : null;

        return DB::transaction(function () use ($by, $audit, $to, $data, $label): Point {
            $point = Point::create([
                'audit_id' => $audit?->id, 'what' => $data['what'], 'weight' => $data['weight'], 'title' => trim($data['title']), 'kind' => $label === null ? null : $data['kind'], 'about' => $label === null ? null : $data['about'], 'label' => $label,
                'to_id' => $to->id, 'to_name' => $to->name, 'due_on' => $data['due'], 'by_id' => $by->id, 'by_name' => $by->name,
            ]);
            $this->say($by, $point, 'asked', $data['words']);
            $this->history->record('audit.asked', 'audit', $point->id, $point->title, after: ['who answers' => $to->name, 'until' => $data['due']], actor: $by);

            return $point;
        });
    }

    public function answer(User $by, Point $point, string $words, ?UploadedFile $file): void
    {
        DB::transaction(function () use ($by, $point, $words, $file): void {
            $point = $this->lock($point);
            match (true) {
                $point->to_id !== $by->id => throw new Wrong("{$point->to_name} answers this."),
                $point->state === 'done' => throw new Wrong('This is finished already.'),
                default => null,
            };
            $this->say($by, $point, 'answered', $words, $file);
            $point->update(['state' => 'answered']);
            $this->history->record('audit.answered', 'audit', $point->id, $point->title, actor: $by);
        });
    }

    /** The auditor is content, or needs more. */
    public function judge(User $by, Point $point, bool $done, ?string $words, ?string $due): void
    {
        DB::transaction(function () use ($by, $point, $done, $words, $due): void {
            $point = $this->lock($point);
            if ($point->state === 'done') {
                throw new Wrong('This is finished already.');
            }
            if ($done && $point->what === 'finding' && ! $point->words()->where('what', 'answered')->exists()) {
                throw new Wrong('Nobody answered yet. A finding is finished when there is an answer.');
            }
            if (! $done || ($words ?? '') !== '') {
                $this->say($by, $point, $done ? 'done' : 'again', (string) $words);
            }
            $point->update($done ? ['state' => 'done', 'closed_at' => now()] : ['state' => 'asked', 'due_on' => $due ?? $point->due_on]);
            $this->history->record($done ? 'audit.done' : 'audit.again', 'audit', $point->id, $point->title, actor: $by);
        });
    }

    public function close(User $by, Audit $audit, string $words): void
    {
        DB::transaction(function () use ($by, $audit, $words): void {
            $audit = Audit::whereKey($audit->id)->lockForUpdate()->firstOrFail();
            $this->mustBeOpen($audit);
            $open = Item::query()->whereIn('sample_id', $audit->samples()->select('id'))->whereNull('ok')->count();
            if ($open > 0) {
                throw new Wrong($open === 1 ? 'One thing was not looked at yet.' : "{$open} things were not looked at yet.");
            }
            // What is still to do goes on after the report. That is the reason for a report.
            $audit->update(['state' => 'closed', 'words' => trim($words), 'closed_at' => now()]);
            $this->history->record('audit.closed', 'audit', $audit->id, $audit->name, actor: $by);
        });
    }

    public function odd(User $by, string $id, string $state, ?string $note): void
    {
        DB::transaction(function () use ($by, $id, $state, $note): void {
            $one = DB::table('odd_things')->where('id', $id)->lockForUpdate()->first() ?? throw new Wrong('This is not there any more.');
            DB::table('odd_things')->where('id', $id)->update(['state' => $state, 'note' => $note, 'by_name' => $by->name, 'updated_at' => now()]);
            $this->history->record($state === 'fine' ? 'odd.fine' : 'odd.asked', 'audit', $id, mb_substr($one->title, 0, 200), reason: $note, actor: $by);
        });
    }

    public function works(User $person): bool
    {
        return $this->access->of($person)->contains(fn (Assignment $one): bool => ! in_array($one->role, ['farmer', 'buyer'], true));
    }

    private function say(User $by, Point $point, string $what, string $words, ?UploadedFile $file = null): void
    {
        $path = $file?->store('audit');
        Said::create(['point_id' => $point->id, 'what' => $what, 'words' => trim($words), 'file_path' => $path === false ? null : $path, 'file_name' => $file === null ? null : mb_substr($file->getClientOriginalName(), -150), 'by_id' => $by->id, 'by_name' => $by->name, 'created_at' => now()]);
    }

    private function mustBeOpen(Audit $audit): void
    {
        if ($audit->state !== 'open') {
            throw new Wrong('This audit is closed. Start a new one.');
        }
    }

    private function lock(Point $point): Point
    {
        return Point::whereKey($point->id)->lockForUpdate()->firstOrFail();
    }

    /** What an answer may bring. Nothing that runs. */
    public const FILES = 'nullable|file|max:12288|mimes:pdf,jpg,jpeg,png,webp,csv,txt,xlsx,docx';

    public function file(Said $said): ?string
    {
        return $said->file_path !== null && Storage::exists($said->file_path) ? $said->file_path : null;
    }
}
