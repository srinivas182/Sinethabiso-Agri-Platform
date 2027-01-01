<?php

namespace Modules\Nursery;

use Illuminate\Support\Facades\DB;

/** What goes wrong in a nursery while nobody looks. */
class Warnings
{
    /** @return iterable<array<string, mixed>> */
    public function find(): iterable
    {
        $of = fn () => DB::table('batches')->join('nurseries', 'nurseries.id', '=', 'batches.nursery_id')->groupBy('nurseries.id', 'nurseries.name', 'nurseries.area_id')->selectRaw('nurseries.id, nurseries.name, nurseries.area_id, count(*) AS n, sum(alive) AS plants');
        $many = fn (int $n, string $one, string $more): string => $n === 1 ? "One {$one}" : "{$n} {$more}";

        foreach ($of()->where('state', 'planned')->where('sow_on', '<', today()->subDays(2))->get() as $one) {
            yield ['key' => "sow:{$one->id}", 'kind' => 'nursery', 'area' => $one->area_id, 'tone' => 'bad', 'picture' => 'seed', 'title' => $many($one->n, 'batch is', 'batches are')." not sown in {$one->name}.", 'text' => 'Each day later, the farmers wait a day longer', 'href' => "/hq/nursery?nursery={$one->id}", 'right' => 'nursery.plan'];
        }
        $dry = DB::table('nursery_places')->join('nurseries', 'nurseries.id', '=', 'nursery_places.nursery_id')->whereNull('nursery_places.closed_at')->where(fn ($query) => $query->whereNull('watered_on')->orWhere('watered_on', '<', today()->subDay()))
            ->whereExists(fn ($query) => $query->from('batches')->whereColumn('batches.place_id', 'nursery_places.id')->whereIn('state', ['growing', 'ready'])->where('sown_on', '<', today()->subDay()))
            ->groupBy('nurseries.id', 'nurseries.name', 'nurseries.area_id')->selectRaw("nurseries.id, nurseries.name, nurseries.area_id, string_agg(nursery_places.name, ', ') AS places")->get();
        foreach ($dry as $one) {
            yield ['key' => "dry:{$one->id}", 'kind' => 'nursery', 'area' => $one->area_id, 'tone' => 'bad', 'picture' => 'can', 'title' => "No water written down since yesterday in {$one->name}.", 'text' => $one->places, 'href' => "/hq/nursery?nursery={$one->id}", 'right' => 'nursery.plan'];
        }
        foreach ($of()->where('state', 'growing')->whereRaw('coalesce(look_on, ready_on - ?::int) < ?', [Batch::LOOK_BEFORE, today()->subDays(3)])->get() as $one) {
            yield ['key' => "check:{$one->id}", 'kind' => 'nursery', 'area' => $one->area_id, 'tone' => 'wait', 'picture' => 'tray', 'title' => $many($one->n, 'batch waits', 'batches wait')." for a check in {$one->name}.", 'text' => "{$one->plants} plants cannot leave", 'href' => '/hq/nursery/check', 'right' => 'nursery.release'];
        }
        foreach ($of()->where('state', 'ready')->where('old_on', '<=', today()->addDays(3))->get() as $one) {
            yield ['key' => "old:{$one->id}", 'kind' => 'nursery', 'area' => $one->area_id, 'tone' => 'bad', 'picture' => 'tray', 'title' => "{$one->plants} seedlings get too old in {$one->name}.", 'text' => 'Bring them to farmers in the next days', 'href' => "/hq/nursery/batches?nursery={$one->id}&show=ready", 'right' => 'nursery.plan'];
        }
        // Seed that the plan of the next two weeks needs, and that is not there.
        $short = DB::select("SELECT n.id, n.name, n.area_id, c.id AS crop, c.name->>'en' AS called, c.picture, p.seeds AS needed, coalesce(l.seeds, 0) AS here FROM
            (SELECT nursery_id, crop_id, sum(seeds) AS seeds FROM batches WHERE state = 'planned' AND sow_on <= ? GROUP BY nursery_id, crop_id) p
            LEFT JOIN (SELECT nursery_id, crop_id, sum(\"left\") AS seeds FROM seed_lots WHERE closed_at IS NULL AND (best_before IS NULL OR best_before >= ?) GROUP BY nursery_id, crop_id) l USING (nursery_id, crop_id)
            JOIN nurseries n ON n.id = p.nursery_id JOIN crops c ON c.id = p.crop_id WHERE p.seeds > coalesce(l.seeds, 0)", [today()->addDays(14)->toDateString(), today()->toDateString()]);
        foreach ($short as $one) {
            yield ['key' => "seed:{$one->id}:{$one->crop}", 'kind' => 'nursery', 'area' => $one->area_id, 'tone' => 'bad', 'picture' => 'seed', 'title' => "Not enough seed of {$one->called} in {$one->name}.", 'text' => number_format($one->needed - $one->here).' more for the next 2 weeks', 'href' => "/hq/nursery/seed?nursery={$one->id}", 'right' => 'nursery.plan'];
        }
    }
}
