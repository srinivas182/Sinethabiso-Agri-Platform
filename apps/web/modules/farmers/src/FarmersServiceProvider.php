<?php

namespace Modules\Farmers;

use App\Platform\Privacy\PersonData;
use App\Platform\Safety\KeyParts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;

class FarmersServiceProvider extends ServiceProvider
{
    public function boot(PersonData $data): void
    {
        app(KeyParts::class)->locked('farmers', ['id_number'], fn (array $open, object $row, string $key): array => ['id_hash' => IdNumber::hash((string) $open['id_number'], $key)]);
        MyData::add($data);
        $this->commands([ForgottenCommand::class]);
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(fn () => self::forgetLists())->name('farmers-lists')->dailyAt('02:20')->onOneServer());
    }

    /** A list that somebody uploaded holds names and phones. After 30 days only the sums stay. */
    public static function forgetLists(): void
    {
        foreach (DB::table('farmer_imports')->where('created_at', '<', now()->subDays(30))->where(fn ($query) => $query->whereNotNull('path')->orWhereRaw("problems <> '[]'::jsonb"))->limit(500)->get(['id', 'path']) as $one) {
            if ($one->path !== null) {
                Storage::delete($one->path);
            }
            DB::table('farmer_imports')->where('id', $one->id)->update(['path' => null, 'problems' => '[]']);
        }
    }
}
