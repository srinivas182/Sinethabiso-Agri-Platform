<?php

namespace Modules\Market;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Modules\Market\Pay\ExampleService;
use Modules\Market\Pay\PayService;

/** Paying at once. Without a service, a buyer pays into the bank account as before. */
class Paying
{
    public function __construct(private readonly Settings $settings, private readonly History $history) {}

    /** Which service is there. A real one comes when the customer has a contract with a licensed provider. */
    public function service(): ?PayService
    {
        return ! app()->isProduction() && $this->settings->get('market.pay-example') === true ? new ExampleService : null;
    }

    /** @return string Where the buyer goes now */
    public function start(User $by, Order $order): string
    {
        $service = $this->service() ?? throw new Wrong('Pay into the bank account, with the number of the bill.');

        return DB::transaction(function () use ($by, $order, $service): string {
            $order = Order::query()->with('income')->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($order->bill(), ['open', 'late'], true) || $order->due < 1) {
                throw new Wrong('There is nothing to pay.');
            }
            $pay = Payment::query()->where('order_id', $order->id)->where('state', 'open')->where('cents', $order->due)->first() ?? Payment::create(['order_id' => $order->id, 'service' => $service->key(), 'cents' => $order->due, 'by_id' => $by->id]);
            $start = $service->start($pay->id, $pay->cents, "Order {$order->number}");
            $pay->update(['ref' => $start['ref']]);

            return $start['url'];
        });
    }

    /** The bill is paid only when the service itself says so. The line of the bank comes later and fits the bill as always. */
    public function look(Payment $pay): bool
    {
        if ($pay->state === 'paid') {
            return true;
        }
        $service = $this->service();
        if ($service === null || $service->key() !== $pay->service || $pay->ref === null || ! $service->isPaid($pay->ref)) {
            return false;
        }
        DB::transaction(function () use ($pay): void {
            $one = Payment::whereKey($pay->id)->lockForUpdate()->firstOrFail();
            if ($one->state === 'open') {
                $one->update(['state' => 'paid']);
                $one->order->update(['paid_at' => now()]);
                $this->history->record('order.paid', 'order', $one->order_id, $one->order->number, after: ['rand' => $one->cents / 100, 'by' => $one->service]);
            }
        });

        return true;
    }
}
