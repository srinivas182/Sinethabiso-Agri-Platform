<?php

namespace Modules\PlatformHq;

use App\Models\User;
use App\Platform\Brand\Brand;
use App\Platform\History\History;
use App\Platform\Mail\Mail;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class Customers
{
    /** The caretaker calls every ten minutes. After an hour without a call something is wrong. */
    public const QUIET = 60;

    public function __construct(private readonly History $history) {}

    /**
     * @param  array{name: string, address: string, country: string, contact: string|null, channel: string}  $data
     * @return array{Customer, string} The customer, and the code that is shown once
     */
    public function add(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            $customer = Customer::create($data);
            $this->history->record('hq.customer', 'customer', $customer->id, $customer->name);

            return [$customer, $this->code($customer)];
        });
    }

    /** One installation, in the next seven days. Also for a new server of the same customer. */
    public function code(Customer $customer): string
    {
        $code = Str::random(40);
        $customer->update(['code_hash' => hash('sha256', $code), 'code_until' => now()->addDays(7)]);
        $this->history->record('hq.code', 'customer', $customer->id, $customer->name);

        return $code;
    }

    public static function byCode(string $code): ?Customer
    {
        return Customer::where('code_hash', hash('sha256', $code))->where('code_until', '>', now())->first();
    }

    /** The new server shows the code one time and gets its own key. An older key of this customer ends. */
    public function begin(string $code): ?string
    {
        return DB::transaction(function () use ($code): ?string {
            $customer = self::byCode($code);
            if ($customer === null) {
                return null;
            }
            $token = 'tsc_'.Str::random(48);
            // Only the first of two who show the same code.
            $mine = Customer::whereKey($customer->id)->where('code_hash', hash('sha256', $code))->update(['code_hash' => null, 'code_until' => null, 'token_hash' => hash('sha256', $token), 'state' => 'new', 'place' => Customer::PLACES['new'], 'updated_at' => now()]);

            return $mine === 1 ? $token : null;
        });
    }

    /** @param array<string, mixed> $facts Checked already, and nothing else than what we want to know */
    public function hello(Customer $customer, array $facts): void
    {
        $last = $facts['last'] ?? null;
        unset($facts['last']);
        $trouble = self::trouble($facts, is_array($last) ? $last : null);
        $state = $trouble === [] ? 'good' : 'bad';
        DB::transaction(function () use ($customer, $facts, $last, $trouble, $state): void {
            if (is_array($last)) {
                DB::table('platform_installs')->insertOrIgnore(['id' => Str::uuid7()->toString(), 'customer_id' => $customer->id, 'number' => $last['number'], 'result' => $last['result'], 'why' => $last['why'] ?? null, 'at' => Carbon::parse($last['at'])]);
            }
            $customer->update(['facts' => $facts, 'trouble' => $trouble, 'state' => $state, 'place' => Customer::PLACES[$state], 'seen_at' => now(), ...($state === 'good' ? ['told_at' => null] : [])]);
        });
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  array<string, mixed>|null  $last
     * @return list<string>
     */
    public static function trouble(array $facts, ?array $last): array
    {
        $names = ['database' => 'The database', 'memory' => 'The fast memory', 'files' => 'The storage of files', 'worker' => 'The background jobs', 'clock' => 'The clock', 'modules' => 'A module'];
        $all = [];
        foreach ($facts['checks'] ?? [] as $one) {
            if (! $one['ok']) {
                $all[] = ($names[$one['key']] ?? 'A part').' does not work.';
            }
        }
        $backup = $facts['backup'] ?? null;
        if ($backup === null || Carbon::parse($backup['at'])->lt(now()->subHours(30))) {
            $all[] = $backup === null ? 'There is no backup yet.' : 'The last backup is '.Carbon::parse($backup['at'])->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE).' old.';
        } elseif (! $backup['elsewhere']) {
            $all[] = 'The backup lies only on the same server.';
        }
        $practice = $facts['practice'] ?? null;
        if ($practice !== null && ! $practice['ok']) {
            $all[] = 'A backup could not be read in the practice.';
        } elseif ($practice !== null && Carbon::parse($practice['at'])->lt(now()->subDays(10))) {
            $all[] = 'Nobody tried a backup for '.Carbon::parse($practice['at'])->diffForHumans(syntax: CarbonInterface::DIFF_ABSOLUTE).'.';
        }
        if (isset($facts['free_gb']) && $facts['free_gb'] < 5) {
            $all[] = "Only {$facts['free_gb']} GB are free.";
        }
        if (($last['result'] ?? 'done') !== 'done') {
            $all[] = 'The last update did not stay. '.(Install::WHY[$last['why'] ?? ''] ?? '').'.';
        }

        return $all;
    }

    public function change(Customer $customer, string $channel, ?string $contact): void
    {
        DB::transaction(function () use ($customer, $channel, $contact): void {
            $before = $customer->channel;
            $customer->update(['channel' => $channel, 'contact' => $contact]);
            $this->history->record('hq.customer-changed', 'customer', $customer->id, $customer->name, ['updates' => $before], ['updates' => $channel]);
        });
    }

    /** The customer leaves. The server goes on without us and gets no updates any more. */
    public function stop(Customer $customer): void
    {
        DB::transaction(function () use ($customer): void {
            $customer->update(['state' => 'stopped', 'place' => Customer::PLACES['stopped'], 'token_hash' => null, 'code_hash' => null, 'trouble' => []]);
            $this->history->record('hq.customer-stopped', 'customer', $customer->id, $customer->name);
        });
    }

    /** Who did not call for an hour is quiet, and our team gets one letter for each trouble. */
    public function watch(Mail $mail, Brand $brand): int
    {
        Customer::query()->whereIn('state', ['good', 'bad'])->where('seen_at', '<', now()->subMinutes(self::QUIET))->update(['state' => 'quiet', 'place' => Customer::PLACES['quiet'], 'trouble' => json_encode(['We hear nothing from this server.']), 'updated_at' => now()]);
        $open = Customer::query()->whereIn('state', ['bad', 'quiet'])->whereNull('told_at')->where('updated_at', '>', now()->subDays(2))->orderBy('place')->limit(50)->get();
        if ($open->isEmpty() || ! $mail->ready()) {
            return 0;
        }
        $words = $open->map(fn (Customer $one): string => "{$one->name}: ".implode(' ', $one->trouble))->implode("\n");
        $to = User::query()->where('is_owner', true)->whereNull('blocked_at')->whereNotNull('email')->limit(20)->get();
        foreach ($to as $one) {
            try {
                $mail->send((string) $one->email, $one->name, "{$open->count()} ".($open->count() === 1 ? 'customer needs' : 'customers need').' us', '<p style="font:18px/1.5 sans-serif">'.nl2br(e($words)).'</p><p><a href="'.e(url('/hq/customers')).'">'.e(url('/hq/customers')).'</a></p>', $words."\n\n".url('/hq/customers'));
            } catch (Throwable $problem) {
                Log::error('The letter about customers did not go out', ['why' => $problem->getMessage()]);

                return 0;
            }
        }
        Customer::whereIn('id', $open->modelKeys())->update(['told_at' => now()]);

        return $open->count();
    }
}
