<?php

namespace Modules\Messages;

use App\Platform\Languages\Languages;
use App\Platform\Modules\ModuleManager;
use App\Platform\Settings\Settings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\Training\TrainingDay;

/** Each morning: the farmers of a ward hear about the training of tomorrow. Only when the customer switched it on. */
class RemindTraining implements ShouldQueue
{
    use Queueable;

    public function handle(Messages $messages, Settings $settings, ModuleManager $modules, Languages $languages): void
    {
        if ($settings->get('messages.training') !== true || ! $modules->isOn('messages') || ! $modules->isOn('training') || $messages->post() === null) {
            return;
        }
        $tomorrow = Carbon::now((string) config('tshala.zone'))->addDay()->toDateString();
        $ready = collect($messages->topics())->firstWhere('key', 'training')['texts'] ?? [];
        foreach (TrainingDay::query()->where('on_day', $tomorrow)->whereNull('cancelled_at')->whereNull('done_at')->with(['lesson', 'area'])->lazyById(200) as $day) {
            $about = "training:{$day->id}";
            if (Message::where('about', $about)->exists()) {
                continue;
            }
            $texts = [];
            foreach ($ready as $language => $words) {
                $title = $day->lesson->title[$language] ?? null;
                // Half a message in English helps nobody: without the name of the lesson this language waits.
                if ($title !== null) {
                    $texts[$language] = strtr($words, ['[what]' => $title, '[day]' => Carbon::parse($tomorrow)->locale($language)->isoFormat('dddd D MMMM'), '[time]' => $day->at_time === null ? '08:00' : substr($day->at_time, 0, 5), '[place]' => $day->place]);
                }
            }
            if ($day->at_time === null) {
                $texts = array_map(fn (string $one): string => str_replace(' at 08:00', '', $one), $texts);
            }
            try {
                $messages->write(null, $day->area, ['topic' => 'training', 'farms' => $day->lesson->farms, 'texts' => $texts, 'urgent' => false, 'at' => null], $about);
            } catch (Wrong $wrong) {
                Log::info('No reminder for a training day', ['day' => $day->id, 'why' => $wrong->getMessage()]);
            }
        }
    }
}
