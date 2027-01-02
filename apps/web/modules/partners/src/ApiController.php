<?php

namespace Modules\Partners;

use App\Platform\Field\Produce;
use App\Platform\Field\WardParts;
use App\Platform\People\Area;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Market\Buyer;
use Modules\Market\Order;
use Modules\Market\Orders;
use Modules\Market\Place;
use Modules\Market\SalePrices;
use Modules\Market\Stock;
use Modules\Market\Story;
use Modules\Market\Wrong as MarketWrong;

/** What the computer of a partner can ask. Each answer says the same as the shop. */
class ApiController
{
    public function __construct(private readonly Orders $orders, private readonly Shapes $shapes) {}

    public function me(Request $request): JsonResponse
    {
        $me = $this->partner($request);

        return new JsonResponse(['name' => $me->name, 'buyer' => $me->buyer?->name, 'may' => $me->may, 'calls_a_minute' => $me->a_minute, 'places' => $me->buyer === null ? [] : $me->buyer->places()->get(['id', 'name', 'address'])]);
    }

    public function stock(Request $request, Stock $stock, SalePrices $prices): JsonResponse
    {
        $first = Orders::first();
        $check = Validator::make($request->query(), ['day' => 'nullable|date_format:Y-m-d']);
        $day = $check->fails() ? null : Carbon::parse((string) ($request->query('day') ?? $first->toDateString()));
        if ($day === null || $day->lt($first) || $day->gt(today()->addDays(Orders::AHEAD))) {
            return KnowPartner::no(422, "Choose a day from {$first->toDateString()} to ".today()->addDays(Orders::AHEAD)->toDateString().'.');
        }
        $food = Cache::remember('partner.stock:'.$day->toDateString(), 15, function () use ($stock, $prices, $day): array {
            $now = $prices->today();

            return array_values($stock->there($day)->filter(fn (object $one): bool => isset($now[$one->product][$one->grade]))->map(fn (object $one): array => [
                'product' => $one->product, 'name' => $one->called, 'grade' => $one->grade, 'cheaper' => (int) $one->off, 'unit' => $one->unit, 'there' => (int) $one->amount, 'price_cents' => $prices->one($one->product, $one->grade, (int) $one->off, $now), 'good_until' => $one->until, 'farms' => (int) $one->farms,
            ])->all());
        });

        return new JsonResponse(['day' => $day->toDateString(), 'currency' => 'ZAR', 'food' => $food]);
    }

    public function coming(WardParts $wards, Produce $produce): JsonResponse
    {
        return new JsonResponse(Cache::remember('partner.coming', 900, function () use ($wards, $produce): array {
            $names = array_column($produce->all(), null, 'key');
            $all = [];
            foreach ($wards->comesTo(Area::nation()->path, today()->addWeeks(12)) as $product => $weeks) {
                if (isset($names[$product])) {
                    $all[] = ['product' => $product, 'name' => $names[$product]['name']['en'], 'unit' => $names[$product]['unit'], 'weeks' => array_map(fn (string $week, float $n): array => ['week' => $week, 'about' => (int) $n], array_keys($weeks), $weeks)];
                }
            }

            return ['note' => 'What grows now. The weather can change it.', 'food' => $all];
        }));
    }

    public function orders(Request $request): JsonResponse
    {
        $page = Order::query()->where('buyer_id', $this->buyer($request)->id)->with(['lines', 'income', 'buyer.area', 'place.area'])->orderByDesc('day')->orderByDesc('id')->cursorPaginate(50);

        return new JsonResponse(['orders' => array_map(fn (Order $one): array => $this->shapes->order($one), $page->items()), 'next' => $page->nextCursor()?->encode()]);
    }

    public function order(Request $request, string $number): JsonResponse
    {
        $order = $this->find($request, $number);

        return $order === null ? KnowPartner::no(404, 'You have no order with this number.') : new JsonResponse($this->shapes->order($order));
    }

    public function book(Request $request): JsonResponse
    {
        $check = Validator::make($request->all(), [
            'day' => 'required|date_format:Y-m-d', 'your_number' => 'nullable|string|max:60', 'note' => 'nullable|string|max:200', 'place' => 'nullable|uuid',
            'lines' => 'required|array|min:1|max:100', 'lines.*.product' => 'required|string|max:60', 'lines.*.grade' => ['required', Rule::in(['A', 'B', 'C'])], 'lines.*.cheaper' => 'nullable|integer|between:0,90', 'lines.*.amount' => 'required|integer|between:1,1000000', 'lines.*.price_cents' => 'nullable|integer|min:1',
        ]);
        if ($check->fails()) {
            return new JsonResponse(['message' => $check->errors()->first(), 'errors' => $check->errors()], 422);
        }
        $data = $check->validated();

        return $this->once($request, function () use ($request, $data): JsonResponse {
            $wants = array_map(fn (array $one): array => ['product' => $one['product'], 'grade' => $one['grade'], 'off' => (int) ($one['cheaper'] ?? 0), 'amount' => (int) $one['amount'], 'price' => isset($one['price_cents']) ? (int) $one['price_cents'] : null], array_values($data['lines']));
            $place = isset($data['place']) ? Place::find($data['place']) : null;
            if (isset($data['place']) && $place === null) {
                return KnowPartner::no(422, 'We do not know this place. Ask /me for your places.');
            }
            $order = $this->orders->book(null, $this->buyer($request), $wants, Carbon::parse($data['day']), $data['note'] ?? null, place: $place, ref: $data['your_number'] ?? null, name: $this->partner($request)->name);

            return $order === null ? KnowPartner::no(422, 'Nothing was booked.') : new JsonResponse($this->shapes->order($order->load(['lines', 'income', 'buyer.area', 'place.area'])), 201);
        });
    }

    public function cancel(Request $request, string $number): JsonResponse
    {
        $order = $this->find($request, $number);
        if ($order === null) {
            return KnowPartner::no(404, 'You have no order with this number.');
        }
        try {
            $this->orders->cancel(null, $order, 'Cancelled by '.$this->partner($request)->name);
        } catch (MarketWrong $wrong) {
            return KnowPartner::no(409, $wrong->getMessage());
        }

        return new JsonResponse($this->shapes->order($order->refresh()->load(['lines', 'income', 'buyer.area', 'place.area'])));
    }

    /** Only loads that are public anyway: who has the crate has the number. */
    public function load(Story $story, string $number): JsonResponse
    {
        $one = $story->of([strtoupper($number)])[strtoupper($number)] ?? null;

        return $one === null ? KnowPartner::no(404, 'We do not know this load.') : new JsonResponse(array_combine(array_map(fn (string $key): string => str_replace(' ', '_', $key), array_keys($one)), $one));
    }

    /**
     * The network breaks, and the computer asks again. With the same word it gets the same answer, and not a second order.
     *
     * @param  Closure(): JsonResponse  $do
     */
    private function once(Request $request, Closure $do): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key');
        if (preg_match('/^[\x21-\x7E]{8,80}$/', $key) !== 1) {
            return KnowPartner::no(422, 'Send the header Idempotency-Key with a word of 8 to 80 letters that is new for each order.');
        }
        $asked = hash('sha256', (string) $request->getContent());
        $me = $this->partner($request);

        return DB::transaction(function () use ($me, $key, $asked, $do): JsonResponse {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["partner:{$me->id}:{$key}"]);
            $before = DB::table('partner_once')->where('partner_id', $me->id)->where('key', $key)->first();
            if ($before !== null) {
                return $before->asked === $asked ? new JsonResponse(json_decode((string) $before->answer, true), (int) $before->status, ['Idempotent-Replay' => 'true']) : KnowPartner::no(409, 'This Idempotency-Key was used for another order.');
            }
            try {
                // A "no" takes back what was booked until then, and can be tried again with the same word.
                $answer = DB::transaction($do);
            } catch (MarketWrong $wrong) {
                return KnowPartner::no(409, $wrong->getMessage());
            }
            if ($answer->getStatusCode() < 300) {
                DB::table('partner_once')->insert(['partner_id' => $me->id, 'key' => $key, 'asked' => $asked, 'status' => $answer->getStatusCode(), 'answer' => (string) $answer->getContent(), 'created_at' => now()]);
            }

            return $answer;
        });
    }

    private function find(Request $request, string $number): ?Order
    {
        return Order::query()->where('buyer_id', $this->buyer($request)->id)->with(['lines', 'income', 'buyer.area', 'place.area'])->where('number', strtoupper($number))->first();
    }

    private function partner(Request $request): Partner
    {
        $partner = $request->attributes->get('partner');

        return $partner instanceof Partner ? $partner : abort(401);
    }

    private function buyer(Request $request): Buyer
    {
        return $this->partner($request)->buyer ?? abort(403);
    }
}
