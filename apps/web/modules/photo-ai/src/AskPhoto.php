<?php

namespace Modules\PhotoAi;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Modules\Crops\Problem;
use Throwable;

/** Sends one photo. The database waits for nobody while the service thinks. */
class AskPhoto implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [20, 120];

    public function __construct(private readonly string $look) {}

    public function handle(PhotoAi $ai): void
    {
        $look = Look::find($this->look);
        if ($look === null || $look->status !== 'waiting') {
            return;
        }
        $path = Problem::find($look->problem_id)?->photo_path;
        $photo = $path === null ? null : Storage::get($path);
        $eyes = $ai->eyes();
        if ($photo === null || $eyes === null || $eyes->key() !== $look->service) {
            $this->over($ai, $look, $photo === null ? 'The photo is gone.' : 'The photo AI is not connected any more.');

            return;
        }
        $look->update(['sent_at' => $look->sent_at ?? now()]);
        try {
            $seen = $eyes->look($photo);
        } catch (CannotLook $problem) {
            if ($problem->again && $this->attempts() < $this->tries) {
                $this->release($this->backoff[$this->attempts() - 1] ?? 120);

                return;
            }
            $this->over($ai, $look, $problem->getMessage());

            return;
        }
        if (! $seen->plant) {
            $look->update(['token' => $seen->token]);
            $this->over($ai, $look, 'The service sees no plant in this photo.');
        } else {
            $look->update(['status' => 'done', 'suggestions' => $seen->suggestions, 'token' => $seen->token, 'message' => $seen->suggestions === [] ? 'The service is not sure about anything.' : null]);
            $ai->heard($look->farmer_id);
        }
        if ($seen->token !== null) {
            // The service keeps photos for months. We take ours back at once.
            ForgetPhoto::dispatch($look->id);
        }
    }

    public function failed(?Throwable $problem): void
    {
        $look = Look::find($this->look);
        if ($look?->status === 'waiting') {
            $this->over(app(PhotoAi::class), $look, 'The service did not answer.');
        }
    }

    private function over(PhotoAi $ai, Look $look, string $words): void
    {
        $look->update(['status' => 'failed', 'message' => $words]);
        $ai->heard($look->farmer_id);
    }
}
