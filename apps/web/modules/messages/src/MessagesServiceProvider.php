<?php

namespace Modules\Messages;

use App\Platform\Field\AlertParts;
use App\Platform\Field\FieldParts;
use App\Platform\Field\YesParts;
use App\Platform\People\Access;
use App\Platform\Privacy\PersonData;
use App\Platform\Safety\KeyParts;
use App\Platform\Support\MonthParts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Farmers\FarmerMerged;

class MessagesServiceProvider extends ServiceProvider
{
    public function boot(FieldParts $parts, AlertParts $alerts, YesParts $yes): void
    {
        app(KeyParts::class)->step('message_lines', Messages::moveKey(...));
        MyData::add(app(PersonData::class));
        $yes->add('messages', 'message', 'SMS to farmers', 'Another person who writes messages, in the area or above', AskMessages::class);
        $alerts->find('messages', function (): iterable {
            foreach (Message::query()->where('state', 'asks')->with('area')->limit(500)->get() as $one) {
                yield ['key' => "check:{$one->id}", 'kind' => 'check', 'area' => $one->area_id, 'right' => 'messages.write', 'not' => $one->made_by_id, 'tone' => 'wait', 'picture' => 'mic', 'title' => "{$one->made_by} wants to write to {$one->people} farmers.", 'text' => 'Look at it, and say yes or no', 'href' => "/hq/messages/{$one->id}"];
            }
            foreach (DB::table('message_replies')->join('areas', 'areas.path', '=', 'message_replies.area_path')->whereNull('done_at')->where('message_replies.created_at', '<', now()->subDay())->groupBy('areas.id', 'areas.name')->selectRaw('areas.id, areas.name, count(*) AS n')->get() as $one) {
                yield ['key' => "replies:{$one->id}", 'kind' => 'help', 'area' => $one->id, 'right' => 'messages.write', 'tone' => 'wait', 'picture' => 'call', 'title' => $one->n === 1 ? "One farmer in {$one->name} answered by SMS." : "{$one->n} farmers in {$one->name} answered by SMS.", 'text' => 'Call back', 'href' => '/hq/messages'];
            }
        });
        // The page of a farmer, and the phone of an officer: what was she told?
        $parts->card('messages', 'heard', fn (string $farmer): array => $this->heard($farmer));
        $parts->news('messages', 'told', function ($me): array {
            $paths = app(Access::class)->where($me, 'farmers.write');
            $list = $paths === [] ? [] : Message::query()->whereIn('state', ['sending', 'done'])->where('day', '>', now()->subDays(30)->toDateString())
                // Also what went to the whole region or nation of this ward.
                ->where(function ($query) use ($paths): void {
                    $query->whereIn('area_path', array_merge(...array_map($this->above(...), $paths)));
                    foreach ($paths as $path) {
                        $query->orWhere('area_path', 'like', $path.'%');
                    }
                })
                ->orderByDesc('created_at')->limit(10)->get()->map(fn (Message $one): array => ['id' => $one->id, 'topic' => $one->topic, 'words' => $one->texts['en'] ?? '', 'farms' => $one->farms, 'day' => $one->day->toDateString(), 'example' => $one->example])->all();

            return [md5((string) json_encode($list)), fn (): array => $list];
        });
        Event::listen(FarmerMerged::class, function (FarmerMerged $one): void {
            DB::table('message_lines')->where('farmer_id', $one->double->id)->update(['farmer_id' => $one->keep->id]);
            DB::table('message_replies')->where('farmer_id', $one->double->id)->update(['farmer_id' => $one->keep->id]);
        });
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => app(MonthParts::class)->prepare('message_lines'))->name('message-parts')->daily()->onOneServer();
            $schedule->job(new RemindTraining)->dailyAt('10:00')->timezone((string) config('tshala.zone'))->onOneServer();
            // A job can be lost with a server. Whatever should go and does not move is woken up. Two jobs of one message do no harm.
            $schedule->call(function (): void {
                Message::query()->whereIn('state', ['ready', 'sending'])->where('go_at', '<', now()->subMinutes(30))->where('updated_at', '<', now()->subMinutes(30))->limit(200)->pluck('id')->each(fn (string $id) => SendMessage::dispatch($id));
            })->name('messages-wake')->everyThirtyMinutes()->onOneServer();
        });
    }

    /** @return list<string> The paths above a path */
    private function above(string $path): array
    {
        $ids = array_values(array_filter(explode('/', $path)));
        $start = str_starts_with($path, '/') ? '/' : '';

        return array_map(fn (int $n): string => $start.implode('/', array_slice($ids, 0, $n)).'/', range(1, max(1, count($ids) - 1)));
    }

    /** @return list<array<string, mixed>> */
    private function heard(string $farmer): array
    {
        return DB::table('message_lines')->join('messages', 'messages.id', '=', 'message_lines.message_id')->where('farmer_id', $farmer)->where('message_lines.day', '>', now()->subDays(180)->toDateString())
            ->whereIn('message_lines.state', ['sent', 'arrived', 'failed'])->orderByDesc('message_lines.day')->orderByDesc('message_lines.created_at')->limit(5)
            ->get(['message_lines.id', 'message_lines.day', 'message_lines.state', 'message_lines.language', 'messages.texts', 'messages.topic', 'messages.example'])
            ->map(fn (object $one): array => ['id' => $one->id, 'day' => $one->day, 'state' => $one->state, 'topic' => $one->topic, 'words' => json_decode($one->texts, true)[$one->language] ?? '', 'example' => (bool) $one->example])->all();
    }
}
