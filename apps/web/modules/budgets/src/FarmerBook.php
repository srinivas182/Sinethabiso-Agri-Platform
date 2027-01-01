<?php

namespace Modules\Budgets;

use Illuminate\Support\Facades\DB;
use Modules\Payments\CameBack;
use Modules\Payments\RunMoved;

/** Writes down what the payment lists do, one line for each ward and not for each farmer. Each farmer stands in the payments. */
class FarmerBook
{
    public function __construct(private readonly Book $book) {}

    public function moved(RunMoved $one): void
    {
        $run = $one->run;
        $line = ['about' => 'run', 'id' => $run->id, 'text' => $run->name, 'by' => (string) $run->agreed_by];
        if ($one->what === RunMoved::AGREED) {
            $wards = fn (string $sum) => DB::table('pay_run_wards')->join('areas', 'areas.id', '=', 'pay_run_wards.area_id')->where('run_id', $run->id)->whereRaw("{$sum} > 0")->orderBy('areas.id')->selectRaw("areas.id AS area_id, areas.path AS area_path, {$sum} AS cents")->get()->map(fn (object $row): array => ['area_id' => $row->area_id, 'area_path' => $row->area_path, 'cents' => (int) $row->cents]);
            $this->book->many($wards('gross'), today(), [...$line, 'debit' => 'farmers.food', 'credit' => 'farmers.owed', 'kind' => 'food']);
            $this->book->many($wards('gross - net'), today(), [...$line, 'debit' => 'farmers.owed', 'credit' => 'farmers.back']);

            return;
        }
        $paid = $run->payments()->where('state', 'paid')->groupBy('area_id', 'area_path')->orderBy('area_id')->selectRaw('area_id, area_path, sum(net)::bigint AS cents')->toBase()->get()->map(fn (object $row): array => ['area_id' => $row->area_id, 'area_path' => $row->area_path, 'cents' => (int) $row->cents]);
        $this->book->many($paid, today(), [...$line, 'debit' => 'farmers.owed', 'credit' => 'farmers.bank']);
    }

    /** The food is open again, and comes back into the book with the next list. */
    public function cameBack(CameBack $one): void
    {
        $it = $one->payment;
        $place = fn (int $cents): array => [['area_id' => $it->area_id, 'area_path' => $it->area_path, 'cents' => $cents]];
        $line = ['about' => 'payment', 'id' => $it->number, 'text' => "{$it->number} came back", 'by' => 'The payments'];
        $this->book->many($place($it->gross), today(), [...$line, 'debit' => 'farmers.owed', 'credit' => 'farmers.food', 'kind' => 'food']);
        $this->book->many($place($it->back), today(), [...$line, 'debit' => 'farmers.back', 'credit' => 'farmers.owed']);
        $one->left && $this->book->many($place($it->net), today(), [...$line, 'debit' => 'farmers.bank', 'credit' => 'farmers.owed']);
    }
}
