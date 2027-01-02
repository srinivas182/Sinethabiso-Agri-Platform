<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\People\Access;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** The car of the market on the phone of a driver. Everything works without network. */
class PhoneDrives
{
    public function __construct(private readonly Drives $drives, private readonly Access $access) {}

    /** @return array{string, Closure(): mixed} */
    public function news(User $me): array
    {
        $value = $this->access->where($me, 'deliveries.write') === [] ? null : Drive::query()->where('driver_id', $me->id)->where('state', '!=', 'done')->whereBetween('day', [today()->subDays(3)->toDateString(), today()->addDays(7)->toDateString()])->with(['orders.buyer.area', 'orders.lines'])->orderBy('day')->orderBy('id')->limit(10)->get()
            ->map(fn (Drive $one): array => [
                'id' => $one->id, 'day' => $one->day->toDateString(), 'car' => $one->car, 'state' => $one->state, 'loads' => $this->drives->loads($one),
                'stops' => $one->orders->map(fn (Order $order): array => ['id' => $order->id, 'number' => $order->number, 'buyer' => $order->buyer->name, 'phone' => $order->buyer->phone, 'address' => $order->buyer->address, 'area' => $order->buyer->area->name, 'note' => $order->note, 'done' => $order->state === 'done',
                    'lines' => $order->lines->where('amount', '>', 0)->values()->map(fn (Line $line): array => ['id' => $line->id, 'name' => $line->name, 'picture' => $line->picture, 'unit' => $line->unit, 'grade' => $line->grade, 'amount' => $line->amount])->all()])->all(),
            ])->all();

        return [md5((string) json_encode($value)), fn () => $value];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function do(string $about, User $me, array $data, Carbon $at): array
    {
        $drive = Str::isUuid($data['drive'] ?? null) ? Drive::query()->where('driver_id', $me->id)->find($data['drive']) : null;
        if ($drive === null) {
            return $this->refused('This car has another driver now.');
        }
        [$clean, $wrong] = Answers::check($about, $data);
        if ($clean === null) {
            return $this->refused((string) $wrong);
        }
        try {
            if ($about === 'load') {
                $this->drives->load($me, $drive, $clean['offer'], (int) $clean['amount']);

                return ['status' => 'done'];
            }
            $order = Str::isUuid($data['order'] ?? null) ? Order::query()->where('drive_id', $drive->id)->find($data['order']) : null;
            if ($order === null) {
                return $this->refused('This is not in your car any more.');
            }
            $about === 'hand' ? $this->drives->hand($me, $order, ['lines' => $clean['lines'], 'proof' => $clean['proof'], 'name' => $clean['name'], 'sign' => $clean['sign'] ?? null], $at) : $this->drives->closed($me, $order);
        } catch (Wrong $wrong) {
            return $this->refused($wrong->getMessage());
        }

        return ['status' => 'done'];
    }

    /** @return array{status: string, message: string} */
    private function refused(string $message): array
    {
        return ['status' => 'refused', 'message' => $message];
    }
}
