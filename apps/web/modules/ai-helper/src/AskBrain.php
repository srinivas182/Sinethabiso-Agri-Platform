<?php

namespace Modules\AiHelper;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** One question to the outside service, away from the web servers. A farmer waits some seconds, so it tries only twice. */
class AskBrain implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 45;

    public function __construct(private readonly string $question) {}

    public function handle(Helper $helper): void
    {
        $question = Question::find($this->question);
        if ($question !== null && ! $helper->think($question, $this->attempts() >= $this->tries)) {
            $this->release(3);
        }
    }

    public function failed(?Throwable $problem): void
    {
        $question = Question::find($this->question);
        if ($question !== null) {
            app(Helper::class)->giveUp($question);
        }
    }
}
