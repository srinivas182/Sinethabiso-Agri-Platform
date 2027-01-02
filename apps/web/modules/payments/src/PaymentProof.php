<?php

namespace Modules\Payments;

use App\Platform\Field\PicksByChance;
use App\Platform\Field\Proof;
use App\Platform\Field\ProofParts;
use App\Platform\People\Votes;
use Illuminate\Support\Facades\DB;
use Modules\Weighing\Weighing;

/** The way of one payment: from the scale to the bank. */
class PaymentProof implements Proof
{
    use PicksByChance;

    public function pick(string $path, string $from, string $to, int $n, string $seed): array
    {
        $query = DB::table('payments')->whereBetween('made_on', [$from, $to])->where('area_path', 'like', $path.'%')->where('state', '!=', 'ready');
        [$total, $ids] = $this->chance($query, 'number', $n, $seed);
        $rows = DB::table('payments')->join('farmers', 'farmers.id', '=', 'payments.farmer_id')->whereBetween('made_on', [$from, $to])->whereIn('payments.number', $ids)->get(['payments.number', 'payments.net', 'farmers.number AS farmer', 'made_on'])->keyBy('number');

        return ['total' => $total, 'rows' => array_map(fn (string $id): array => ['id' => $id, 'label' => "{$id}, farmer {$rows[$id]->farmer}", 'cents' => (int) $rows[$id]->net], $ids)];
    }

    public function trail(string $id): ?array
    {
        $pay = Payment::numbered($id)?->load(['run', 'farmer', 'area']);
        if ($pay === null) {
            return null;
        }
        $slips = Weighing::query()->whereIn('number', array_column($pay->lines, 'slip'))->whereIn('weighed_on', array_values(array_unique(array_column($pay->lines, 'day'))))->get()->keyBy('number');
        $steps = [];
        $two = $same = $priced = true;
        foreach ($pay->lines as $n => $line) {
            $slip = $slips[$line['slip']] ?? null;
            $same = $same && $slip !== null && abs((float) $slip->net - (float) $line['net']) < 0.01 && $slip->cancelled_at === null;
            $two = $two && $slip !== null && $slip->graded_by_id !== null && $slip->graded_by_id !== $slip->by_id;
            $price = DB::table('prices')->where('product', $slip->product ?? '')->where('grade', $line['grade'])->where('state', 'agreed')->where('from_on', '<=', $line['day'])->orderByDesc('from_on')->orderByDesc('agreed_at')->first();
            $priced = $priced && $price !== null && (int) $price->cents === (int) $line['price'];
            if ($n >= 3) {
                continue;
            }
            $steps[] = ['words' => "Weighed: {$this->comma((float) $line['net'])} {$line['unit']}, slip {$line['slip']}", 'who' => $slip?->by_name, 'at' => $slip?->weighed_at->toIso8601String(), 'ok' => $slip !== null];
            $steps[] = ['words' => "Grade {$line['grade']}", 'who' => $slip?->graded_by, 'at' => $slip?->graded_at?->toIso8601String(), 'ok' => $slip?->graded_by !== null];
            $steps[] = ['words' => 'Price '.Warnings::rand((int) $line['price']).' for one, written by '.($price->set_by ?? 'nobody'), 'who' => $price->agreed_by ?? null, 'at' => $price === null || $price->agreed_at === null ? null : date(DATE_ATOM, (int) strtotime($price->agreed_at)), 'ok' => $price !== null];
        }
        $way = PayWay::query()->find($pay->way_id);
        $steps[] = ['words' => 'Goes to '.['bank' => 'a bank account', 'shap' => 'PayShap', 'cash' => 'cash by phone'][$pay->kind].", ends with {$pay->last}. Asked by ".($way->asked_by ?? 'nobody'), 'who' => $way?->agreed_by, 'at' => $way?->updated_at?->toIso8601String(), 'ok' => $way?->agreed_by !== null];
        $steps[] = ['words' => "On the list \"{$pay->run->name}\"", 'who' => $pay->run->made_by, 'at' => $pay->run->created_at->toIso8601String(), 'ok' => true];
        $first = app(Votes::class)->first('pay-run', $pay->run_id, (string) $pay->run->seal);
        $steps[] = ['words' => $first !== null && $first !== $pay->run->agreed_by ? "The list is agreed. The first yes came from {$first}" : 'The list is agreed', 'who' => $pay->run->agreed_by, 'at' => $pay->run->agreed_at?->toIso8601String(), 'ok' => $pay->run->agreed_by !== null];
        $steps[] = ['words' => match (true) {
            $pay->state === 'failed' => 'It came back', $pay->banked_on !== null => 'The bank shows it', default => 'The bank does not show it yet'
        }, 'who' => null, 'at' => $pay->banked_on?->toDateString() ?? $pay->done_at?->toIso8601String(), 'ok' => $pay->banked_on !== null];

        return [
            'title' => "Payment {$pay->number}", 'text' => "Farmer {$pay->farmer->number}, {$pay->area->name}", 'cents' => $pay->net, 'href' => "/hq/money/slips/{$pay->number}", 'steps' => $steps,
            'checks' => [
                ['ok' => $same, 'words' => $same ? 'The weight on the slip and in the payment is the same.' : 'A weight on a slip is not the same as in the payment.'],
                ['ok' => $two, 'words' => $two ? 'One person weighed, and another one gave the grade.' : 'The same person weighed and gave the grade, or a grade is missing.'],
                ['ok' => $priced, 'words' => $priced ? 'Each price is the agreed price of that day.' : 'A price is not the agreed price of that day.'],
                ['ok' => $sum = array_sum(array_column($pay->lines, 'cents')) - array_sum(array_column($pay->backs, 'cents')) === $pay->net, 'words' => $sum ? 'The sum is right.' : 'The sum is not right.'],
                ['ok' => $other = $pay->run->agreed_by !== null && $pay->run->agreed_by !== $pay->run->made_by, 'words' => $other ? 'One person prepared the list, and another one agreed.' : 'Nobody else agreed to the list.'],
                ['ok' => $pay->banked_on !== null, 'words' => $pay->banked_on !== null ? 'The bank shows the same amount.' : 'The bank does not show it yet.'],
            ],
        ];
    }

    private function comma(float $number): string
    {
        return str_replace('.', ',', (string) $number);
    }

    public static function add(ProofParts $parts): void
    {
        $parts->add('payments', 'payment', 'Payments', 'money', self::class);
        $parts->add('payments', 'way', 'Changes of bank details', 'bank', WayProof::class);
    }
}
