<?php

namespace Modules\AiHelper;

use App\Models\User;
use App\Platform\Field\AlertParts;
use App\Platform\Field\FieldParts;
use App\Platform\Field\OwnFacts;
use App\Platform\Field\WardParts;
use App\Platform\People\Area;
use App\Platform\Privacy\PersonData;
use App\Platform\Support\MonthParts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Farmers\FarmerMerged;

class AiHelperServiceProvider extends ServiceProvider
{
    /** Words of people are kept for a year. The sums stay. */
    private const KEEP_MONTHS = 12;

    public function register(): void
    {
        $this->app->singleton(Library::class);
    }

    public function boot(FieldParts $parts, WardParts $wards, AlertParts $alerts, OwnFacts $own): void
    {
        MyData::add($this->app->make(PersonData::class));
        $own->tell('ai-helper', 'officer', '/my/ask', function (string $farmer): array {
            $one = $this->app->make(Helper::class)->officer((string) DB::table('farmers')->where('id', $farmer)->value('area_id'));

            return $one === null ? [] : [['picture' => 'boots', 'key' => $one['phone'] === null ? 'farmer.ask.officer-name' : 'farmer.ask.officer-is', 'blanks' => ['name' => $one['name'], 'phone' => (string) $one['phone']]]];
        });
        $phone = fn (): PhoneHelp => $this->app->make(PhoneHelp::class);
        foreach (['ask.send' => 'send', 'ask.reply' => 'reply', 'ask.pass' => 'pass', 'ask.helped' => 'helped'] as $kind => $about) {
            $parts->work('ai-helper', $kind, fn ($me, $data) => $phone()->do($about, $me, $data));
        }
        $parts->news('ai-helper', 'helper', fn (User $me) => $phone()->book($me));
        $parts->news('ai-helper', 'questions', fn (User $me) => $phone()->questions($me));

        $wards->waits('ai-helper', function (User $me, Area $ward): array {
            $n = Question::query()->where('state', Question::ASKED)->where('for_expert', false)->where('area_path', 'like', $ward->path.'%')->count();

            return $n === 0 ? [] : [['key' => 'questions', 'picture' => 'mic', 'tone' => 'wait', 'title' => $n === 1 ? 'One farmer waits for an answer' : "{$n} questions of farmers wait for an answer", 'text' => 'The helper did not know it', 'href' => '/hq/questions']];
        });
        $alerts->find('ai-helper', function (): iterable {
            foreach (DB::table('helper_questions AS q')->join('areas', 'areas.id', '=', 'q.area_id')->where('q.state', Question::ASKED)->where('for_expert', false)->whereNotNull('farmer_id')
                ->where(fn ($query) => $query->where('q.kind', 'danger')->orWhere('q.created_at', '<', now()->subDays(2)))
                ->groupBy('q.area_id', 'areas.name')->selectRaw("q.area_id, areas.name, count(*) AS n, count(*) FILTER (WHERE q.kind = 'danger') AS danger")->get() as $one) {
                yield $one->danger > 0
                    ? ['key' => "danger:{$one->area_id}", 'kind' => 'help', 'area' => $one->area_id, 'right' => 'farmers.write', 'tone' => 'bad', 'picture' => 'call', 'title' => "Somebody in {$one->name} may be in danger.", 'text' => 'Read the question and call at once', 'href' => '/hq/questions']
                    : ['key' => "questions:{$one->area_id}", 'kind' => 'help', 'area' => $one->area_id, 'right' => 'farmers.write', 'tone' => 'wait', 'picture' => 'mic', 'title' => $one->n === 1 ? "A farmer in {$one->name} waits for an answer." : "{$one->n} farmers in {$one->name} wait for an answer.", 'text' => 'Longer than two days', 'href' => '/hq/questions'];
            }
        });
        Event::listen(FarmerMerged::class, fn (FarmerMerged $one) => DB::table('helper_questions')->where('farmer_id', $one->double->id)->update(['farmer_id' => $one->keep->id]));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => $this->app->make(MonthParts::class)->prepare('helper_questions'))->name('helper-parts')->daily()->onOneServer();
            $schedule->call(fn () => self::forget())->name('helper-forget')->monthlyOn(2, '02:10')->onOneServer();
        });
    }

    /** A whole month goes at once, which costs nothing. */
    public static function forget(): void
    {
        $month = now('UTC')->startOfMonth()->subMonths(self::KEEP_MONTHS + 1);
        DB::table('helper_questions_default')->where('created_at', '<', now()->subMonths(self::KEEP_MONTHS))->delete();
        DB::statement('DROP TABLE IF EXISTS helper_questions_'.$month->format('Y_m'));
    }
}
