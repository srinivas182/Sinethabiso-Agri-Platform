<?php

namespace Modules\PlatformHq;

use App\Platform\Field\SaysNo;
use App\Platform\Modules\ModuleException;
use App\Platform\Modules\ModuleManager;
use Illuminate\Console\Command;
use RuntimeException;

/** The same as the pages, for a script: "tshala:hq on", "key", "release", "step" and "customer". */
class HqCommand extends Command
{
    protected $signature = 'tshala:hq {what : on, key, release, step, customer or demo} {words?* : key: short name and name. step: version. customer: name, address and channel}';

    protected $description = 'For our own team: work with releases and customers without the pages';

    public function handle(ModuleManager $modules, Releases $releases, Customers $customers): int
    {
        /** @var list<string> $words */
        $words = (array) $this->argument('words');
        try {
            switch ($this->argument('what')) {
                case 'on': $modules->switch('platform-hq', true);
                    break;
                case 'key': $releases->addKey($words[0] ?? '', $words[1] ?? '', (string) stream_get_contents(STDIN));
                    break;
                case 'release': $this->line($releases->add((string) stream_get_contents(STDIN), 'A script')->version);
                    break;
                case 'step': $releases->step(Release::where('version', $words[0] ?? '')->firstOrFail());
                    break;
                case 'customer': $this->line($customers->add(['name' => $words[0] ?? '', 'address' => $words[1] ?? '', 'country' => 'South Africa', 'contact' => null, 'channel' => $words[2] ?? 'all'])[1]);
                    break;
                case 'demo': app(Demo::class)->fill();
                    break;
                default: $this->error('on, key, release, step or customer');

                    return self::FAILURE;
            }
        } catch (RuntimeException $no) {
            if (! $no instanceof SaysNo && ! $no instanceof ModuleException) {
                throw $no;
            }
            $this->error($no->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
