<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Platform\Care\Care;
use App\Platform\Field\WardParts;
use App\Platform\Health\Health;
use App\Platform\Health\WorkerBeat;
use App\Platform\History\Seals;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use App\Platform\Privacy\PersonData;
use App\Platform\Settings\Settings;
use App\Platform\SignIn\SecondStep;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\AiHelper;
use Modules\Alerts;
use Modules\Approvals;
use Modules\Budgets;
use Modules\Crops;
use Modules\Dashboards;
use Modules\Distribution;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Funders;
use Modules\Livestock;
use Modules\Market;
use Modules\Messages;
use Modules\Nursery;
use Modules\Payments;
use Modules\Pilot;
use Modules\Privacy;
use Modules\Support;
use Modules\Training\Advice;
use Modules\Training\Lesson;
use Modules\Training\Needs;
use Modules\Training\StartContent;
use Modules\Training\Training;
use Modules\Visits;
use Modules\Weighing;

/** Invented people and areas with a known password, for tests and previews. It refuses to run in production. */
class MakeDemo extends Command
{
    protected $signature = 'tshala:demo';

    protected $description = 'Make demo people and areas for tests and previews';

    public const PASSWORD = 'a-long-test-password';

    /** The demo finance manager shows the second step. */
    public const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    /** role => [name, where] */
    private const PEOPLE = [
        'farmer' => ['Thandi', 'ward'], 'field-officer' => ['Sipho', 'ward'], 'trainer' => ['Lerato', 'ward'],
        'ward-manager' => ['Naledi', 'ward'], 'weighing-clerk' => ['Bongani', 'ward'], 'quality-checker' => ['Busisiwe', 'ward'],
        'nursery-manager' => ['Lindiwe', 'region'], 'nursery-worker' => ['Mpho', 'region'], 'seedling-quality-officer' => ['Kabelo', 'region'],
        'driver' => ['Sello', 'region'], 'market-manager' => ['Kagiso', 'nation'], 'buyer' => ['Fresh Corner', 'nation'],
        'regional-manager' => ['Themba', 'region'], 'provincial-manager' => ['Palesa', 'province'], 'national-executive' => ['Ayanda', 'nation'],
        'group-ceo' => ['Zodwa', 'nation'], 'finance-manager' => ['Rethabile', 'nation'], 'payment-approver' => ['Dineo', 'nation'],
        'internal-auditor' => ['Johan', 'nation'], 'privacy-officer' => ['Nomvula', 'nation'], 'programme-administrator' => ['Sibusiso', 'nation'],
        'support-agent' => ['Zinhle', 'nation'], 'funder' => ['Dr Khoza', 'nation'],
    ];

    public function handle(ModuleManager $modules, SecondStep $second): int
    {
        if (app()->isProduction()) {
            $this->error('Not in production.');

            return self::FAILURE;
        }
        $user = User::firstOrNew(['email' => 'asha@example.com']);
        $user->fill(['name' => 'Asha', 'password' => self::PASSWORD]);
        $user->is_owner = true;
        $user->save();
        if (! $modules->isOn('landing')) {
            $modules->switch('landing', true);
        }

        $places = ['nation' => Area::nation()];
        foreach (['province' => 'KwaZulu-Natal', 'region' => 'Region 7', 'ward' => 'Ward 12'] as $level => $name) {
            $above = end($places);
            $places[$level] = Area::where('parent_id', $above->id)->where('name', $name)->first() ?? $above->addBelow($name);
        }
        foreach (['nation' => ['Gauteng', 'Limpopo'], 'province' => ['Region 6', 'Region 8'], 'region' => ['Ward 11', 'Ward 31', 'Ward 44']] as $level => $names) {
            foreach ($names as $name) {
                Area::where('parent_id', $places[$level]->id)->where('name', $name)->exists() || $places[$level]->addBelow($name);
            }
        }
        $number = 0;
        foreach (self::PEOPLE as $role => [$name, $where]) {
            $person = User::firstOrNew(['email' => $role.'@example.com']);
            // Thandi and her son Sizwe share one phone, like many families.
            $person->fill(['name' => $name, 'phone' => '+2782000'.str_pad((string) ++$number, 4, '0', STR_PAD_LEFT), 'password' => self::PASSWORD])->save();
            Assignment::firstOrCreate(['user_id' => $person->id, 'role' => $role, 'area_id' => $places[$where]->id]);
            if ($role === 'finance-manager' && $person->second_step_at === null) {
                $second->turnOn($person, self::SECRET);
            }
        }
        $son = User::firstOrCreate(['email' => 'sizwe@example.com'], ['name' => 'Sizwe', 'phone' => '+27820000001']);
        Assignment::firstOrCreate(['user_id' => $son->id, 'role' => 'farmer', 'area_id' => $places['ward']->id]);

        // More field officers: one phone gets only a few sign-in codes in an hour, and the tests need more.
        $ntombi = User::firstOrCreate(['email' => 'second-officer@example.com'], ['name' => 'Ntombi', 'phone' => '+27820000040', 'password' => self::PASSWORD]);
        Assignment::firstOrCreate(['user_id' => $ntombi->id, 'role' => 'field-officer', 'area_id' => $places['ward']->id]);
        $vusi = User::firstOrCreate(['email' => 'third-officer@example.com'], ['name' => 'Vusi', 'phone' => '+27820000041', 'password' => self::PASSWORD]);
        Assignment::firstOrCreate(['user_id' => $vusi->id, 'role' => 'field-officer', 'area_id' => $places['ward']->id]);

        $zinhle = User::firstOrCreate(['email' => 'seventh-officer@example.com'], ['name' => 'Zinhle', 'phone' => '+27820000045', 'password' => self::PASSWORD]);
        Assignment::firstOrCreate(['user_id' => $zinhle->id, 'role' => 'field-officer', 'area_id' => $places['ward']->id]);

        $lwazi = User::firstOrCreate(['email' => 'fourth-officer@example.com'], ['name' => 'Lwazi', 'phone' => '+27820000042', 'password' => self::PASSWORD]);
        Assignment::firstOrCreate(['user_id' => $lwazi->id, 'role' => 'field-officer', 'area_id' => $places['ward']->id]);

        $nandi = User::firstOrCreate(['email' => 'fifth-officer@example.com'], ['name' => 'Nandi', 'phone' => '+27820000043', 'password' => self::PASSWORD]);
        Assignment::firstOrCreate(['user_id' => $nandi->id, 'role' => 'field-officer', 'area_id' => $places['ward']->id]);

        $mandisa = User::firstOrCreate(['email' => 'sixth-officer@example.com'], ['name' => 'Mandisa', 'phone' => '+27820000044', 'password' => self::PASSWORD]);
        Assignment::firstOrCreate(['user_id' => $mandisa->id, 'role' => 'field-officer', 'area_id' => $places['ward']->id]);

        // Each of the 6 numbers works once, so each screen size of the tests has its own people for money.
        foreach (['Anele', 'Kholwa', 'Refilwe', 'Pieter', 'Precious', 'Tumelo', 'Ayesha', 'Dumisani', 'Karabo', 'Willem', 'Nolwazi', 'Sifiso'] as $n => $name) {
            $finance = $n % 6 < 3;
            $role = $finance ? 'finance-manager' : 'payment-approver';
            $one = User::firstOrCreate(['email' => ($finance ? 'finance-' : 'approver-').($n % 3 + 1 + intdiv($n, 6) * 3).'@example.com'], ['name' => $name, 'phone' => '+278200000'.(60 + $n), 'password' => self::PASSWORD]);
            Assignment::firstOrCreate(['user_id' => $one->id, 'role' => $role, 'area_id' => $places['nation']->id]);
            if ($one->second_step_at === null) {
                $second->turnOn($one, self::SECRET);
            }
        }

        if (! $modules->isOn('field-app')) {
            $modules->switch('field-app', true);
        }
        $this->farmers($places['ward'], User::where('email', 'field-officer@example.com')->sole());
        if (! $modules->isOn('training')) {
            $modules->switch('training', true);
        }
        $this->training($places['ward'], User::where('email', 'trainer@example.com')->sole());

        if (! $modules->isOn('crops')) {
            $modules->switch('crops', true);
        }
        $this->crops($places['ward'], User::where('email', 'field-officer@example.com')->sole());

        if (! $modules->isOn('photo-ai')) {
            $modules->switch('photo-ai', true);
            // Every page calls it an example, and it never runs in production.
            app(Settings::class)->put('photo-ai.example', true);
        }

        if (! $modules->isOn('livestock')) {
            $modules->switch('livestock', true);
        }
        $this->animals($places['ward'], User::where('email', 'field-officer@example.com')->sole());

        if (! $modules->isOn('weighing')) {
            $modules->switch('weighing', true);
        }
        $this->weighing($places['ward'], User::where('email', 'weighing-clerk@example.com')->sole(), User::where('email', 'quality-checker@example.com')->sole());

        foreach (['visits', 'dashboards'] as $module) {
            if (! $modules->isOn($module)) {
                $modules->switch($module, true);
            }
        }
        $this->wards($places['region'], $places['ward']);
        foreach (['messages', 'alerts'] as $module) {
            if (! $modules->isOn($module)) {
                $modules->switch($module, true);
            }
        }
        $this->office($places['region'], $places['ward']);
        if (! $modules->isOn('nursery')) {
            $modules->switch('nursery', true);
        }
        if (! $modules->isOn('distribution')) {
            $modules->switch('distribution', true);
        }
        $this->nursery($places['region'], $places['ward'], Area::where('parent_id', $places['province']->id)->where('name', 'Region 6')->sole());
        $this->giving($places['ward']);
        if (! $modules->isOn('payments')) {
            $modules->switch('payments', true);
        }
        if (! $modules->isOn('budgets')) {
            $modules->switch('budgets', true);
        }
        $this->money($places['ward']);
        $this->accounts($places['region'], $places['ward']);
        if (! $modules->isOn('market')) {
            $modules->switch('market', true);
        }
        $this->market($places['region'], $places['ward']);
        if (! $modules->isOn('partners')) {
            $modules->switch('partners', true);
        }
        if (! $modules->isOn('approvals')) {
            $modules->switch('approvals', true);
        }
        if (! $modules->isOn('ai-helper')) {
            $modules->switch('ai-helper', true);
            app(Settings::class)->put('helper.example', true);
        }
        $this->helper($places['ward']);
        foreach (['privacy', 'support', 'funders'] as $module) {
            if (! $modules->isOn($module)) {
                $modules->switch($module, true);
            }
        }
        $this->trust($places['nation'], $places['ward']);
        // What a caretaker would write down. There is none in the demo, so nothing is really saved.
        app(Care::class)->note([
            'backup' => ['at' => now()->subHours(5)->toIso8601String(), 'mb' => 312, 'elsewhere' => true], 'free_gb' => 61, 'hq_at' => now()->subMinutes(4)->toIso8601String(),
            'practice' => ['at' => now()->subDays(3)->toIso8601String(), 'backup' => 'example', 'from' => 'elsewhere', 'ok' => true, 'seconds' => 46, 'proof' => ['tables' => 207]],
            'last' => ['number' => 21000, 'result' => 'done', 'why' => null, 'at' => now()->subDays(12)->toIso8601String()],
            'news' => ['version' => '0.22.1', 'urgent' => false, 'notes' => ['The list of jobs opens faster.', 'A backup is tried every week.']],
        ]);
        $this->audit($places['region'], $places['ward']);
        if (! $modules->isOn('pilot')) {
            $modules->switch('pilot', true);
        }
        $this->pilot($places['nation'], $places['region']);

        Cache::put(Health::SCHEDULER_BEAT, now()->toIso8601String(), 3600);
        (new WorkerBeat)->handle();

        return self::SUCCESS;
    }

    /** An invented pilot in its fifth week. The page says that it is an example. */
    private function pilot(Area $nation, Area $region): void
    {
        if (Pilot\Pilot::query()->exists()) {
            return;
        }
        $ayanda = User::where('email', 'national-executive@example.com')->sole();
        $wards = Area::where('parent_id', $region->id)->whereIn('name', ['Ward 12', 'Ward 31'])->get();
        $pilots = app(Pilot\Pilots::class);
        $pilot = $pilots->plan($ayanda, 'First wards of Region 7', array_values($wards->pluck('id')->map(fn ($one): string => (string) $one)->all()), 6);
        foreach ($wards as $n => $ward) {
            foreach (array_slice(['phones', 'scale', 'trained', 'paper', 'call'], 0, $n === 0 ? 5 : 3) as $step) {
                $pilots->tick($ayanda, $pilot, $ward, $step, true);
            }
        }
        $pilots->start($ayanda, $pilot, 'The lawyer reads until Friday. We start with farmers who said yes on paper.', 1);
        DB::table('pilot_weeks')->where('pilot_id', $pilot->id)->delete();
        $pilot->update(['from_on' => today()->startOfWeek()->subWeeks(4), 'example' => true]);
        foreach ([[[6, 11], [188, 196], [7, 10], [19, 84], [14, 31]], [[7, 11], [214, 220], [8, 10], [30, 84], [22, 36]], [[9, 11], [240, 244], [9, 10], [41, 84], [29, 38]], [[10, 11], [251, 254], [9, 10], [49, 84], [33, 40]], [[10, 11], [262, 264], [10, 10], [49, 84], [37, 42]]] as $n => $week) {
            DB::table('pilot_weeks')->insert(['pilot_id' => $pilot->id, 'week' => today()->startOfWeek()->subWeeks(4 - $n)->toDateString(), 'numbers' => json_encode(array_combine(['used', 'slips', 'phones', 'trained', 'easy'], array_map(fn (array $one): array => ['good' => $one[0], 'all' => $one[1]], $week))), 'counted_at' => now()]);
        }
        $people = Assignment::query()->now()->whereIn('area_id', $wards->pluck('id'))->whereHas('user', fn ($query) => $query->whereNotIn('email', ['farmer@example.com', 'ward-manager@example.com', 'sizwe@example.com']))->distinct()->limit(9)->pluck('user_id');
        $troubles = [['net'], ['net', 'phone'], [], ['words'], ['net'], [], ['scale'], [], ['net']];
        foreach ($people->values() as $n => $person) {
            DB::table('pilot_answers')->insert(['id' => (string) str()->uuid7(), 'pilot_id' => $pilot->id, 'area_id' => $wards[0]->id, 'week' => today()->startOfWeek()->toDateString(), 'person_id' => $person, 'farmer' => false, 'easy' => $troubles[$n] === [] ? 'easy' : ($n === 3 ? 'hard' : 'so'), 'wrong' => json_encode($troubles[$n]), 'words' => $n === 0 ? 'Behind the hill nothing is sent until the evening.' : null, 'created_at' => now()]);
        }
    }

    /** Requests about the own data, a leak, people who wait for a call, and the programme of a funder. */
    private function trust(Area $nation, Area $ward): void
    {
        if (Privacy\Ask::query()->exists()) {
            return;
        }
        app(Settings::class)->put('privacy.officer', ['name' => 'Nomvula', 'contact' => '082 000 0021', 'registered' => null]);
        $lindiwe = User::firstOrCreate(['email' => 'tenth-officer@example.com'], ['name' => 'Lindiwe', 'phone' => '+27820000090', 'password' => self::PASSWORD]);
        Assignment::firstOrCreate(['user_id' => $lindiwe->id, 'role' => 'field-officer', 'area_id' => $ward->id]);
        // Somebody who was asked for the year of birth can prove on the phone who is calling.
        DB::statement("UPDATE farmers SET born = 1960 + abs(hashtext(number)) % 45, sex = CASE WHEN abs(hashtext(id::text)) % 10 < 6 THEN 'woman' ELSE 'man' END WHERE born IS NULL");
        Farmer::where('name', 'Bheki Mthembu')->update(['born' => 1968, 'sex' => 'man']);
        Farmer::whereIn('name', ['Thandi', 'Nomsa Dlamini', 'Zanele Khumalo', 'Gogo Maseko'])->update(['sex' => 'woman']);
        Farmer::where('name', 'Gogo Maseko')->update(['born' => 1951]);
        $rights = app(Privacy\Rights::class);
        $sipho = User::where('email', 'field-officer@example.com')->sole();
        $nomvula = User::where('email', 'privacy-officer@example.com')->sole();
        $find = fn (string $name): Farmer => Farmer::where('name', $name)->sole();
        $old = function (Privacy\Ask $ask, int $days): Privacy\Ask {
            DB::table('privacy_requests')->where('id', $ask->id)->update(['created_at' => now()->subDays($days), 'due_on' => today()->addDays(Privacy\Rights::DAYS - $days)]);

            return $ask->refresh();
        };
        $done = $old($rights->ask($sipho, $find('Gogo Maseko'), 'see', null, 'app'), 34);
        $rights->done($nomvula, $done, 'Sipho brought the paper and read it with the farmer.');
        $old($rights->ask($sipho, $find('Bheki Mthembu'), 'correct', 'My pond is 400 square metres, and not 40', 'app'), 24);
        $old($rights->ask($sipho, $find('Jabu Ndlovu'), 'stop', 'Do not show my peaches on the wall', 'office'), 6);
        // Far from the wards where plants and money move in the demo, because those must be finished first.
        foreach (Farmer::query()->here()->whereRaw("name ~ 'of Ward [0-9]{3}$'")->orderBy('name')->limit(60)->get()->filter(fn (Farmer $one): bool => app(PersonData::class)->reasonsToWait($one->id) === [])->take(6)->values() as $n => $farmer) {
            $old($rights->ask($sipho, $farmer, 'erase', $n === 0 ? 'I moved to the city' : null, 'office'), 3 + $n);
        }
        Privacy\Breach::create(['number' => Privacy\Rights::number('B'), 'title' => 'A phone with the field app was stolen', 'what' => 'The phone lay in the car. It was locked with the 4 numbers.', 'data' => ['names', 'phones', 'places'], 'people' => 'About 60', 'found_at' => now()->subHours(20), 'stopped' => 'We erased the phone from far, and nobody had opened it.', 'stopped_at' => now()->subHours(18), 'made_by' => $nomvula->name]);

        $desk = app(Support\Desk::class);
        foreach ([['Mama Zondi', '+27820000701', 'sign-in', 'The six numbers do not come', 40], ['Petrus', '+27820000702', 'money', null, 190], ['Busi', '+27820000703', 'phone', 'My old phone is broken', 300], ['Kamo', '+27820000704', 'other', null, 400]] as [$name, $phone, $about, $words, $minutes]) {
            $call = $desk->ask(null, ['name' => $name, 'phone' => $phone, 'about' => $about, 'words' => $words]);
            DB::table('support_calls')->where('id', $call->id)->update(['created_at' => now()->subMinutes($minutes)]);
        }

        // The months before, so that the picture of a season shows.
        foreach ([2 => 0.8, 3 => 0.55, 4 => 0.35, 5 => 0.6, 6 => 0.45, 7 => 0.2] as $back => $part) {
            DB::insert('INSERT INTO ward_month_weights (area_id, month, area_path, product, amount) SELECT area_id, ?::date, area_path, product, round(amount * ?) FROM ward_month_weights WHERE month = ? ON CONFLICT DO NOTHING', [today()->startOfMonth()->subMonths($back)->toDateString(), $part, today()->startOfMonth()->subMonth()->toDateString()]);
        }
        $programme = Funders\Programme::create(['name' => 'Food from every ward', 'funder' => 'Green Valley Fund (invented)', 'about' => 'New farmers get plants, lessons and a fair buyer.', 'from_on' => today()->startOfMonth()->subMonths(7), 'to_on' => today()->addMonths(16)->endOfMonth(), 'goals' => ['farmers' => 60, 'women' => 50, 'young' => 30, 'trained' => 80, 'kg' => 90000]]);
        $programme->areas()->sync([$nation->id]);
        $programme->people()->sync([User::where('email', 'funder@example.com')->value('id')]);
        app(Funders\Count::class)->programme($programme);
    }

    /** Farmers asked, the helper found some answers, and two wait for a person. */
    private function helper(Area $ward): void
    {
        if (AiHelper\Question::query()->exists()) {
            return;
        }
        $helper = app(AiHelper\Helper::class);
        $sipho = User::where('email', 'field-officer@example.com')->sole();
        $khanya = User::firstOrCreate(['email' => 'ninth-officer@example.com'], ['name' => 'Khanya', 'phone' => '+27820000049', 'password' => self::PASSWORD]);
        Assignment::firstOrCreate(['user_id' => $khanya->id, 'role' => 'field-officer', 'area_id' => $ward->id]);
        $ask = function (string $name, string $words, int $hours, bool $voice = true) use ($helper, $ward): AiHelper\Question {
            $farmer = Farmer::with('user')->where('name', $name)->sole();
            $who = $farmer->user ?? User::firstOrCreate(['email' => Str::slug($name).'@example.com'], ['name' => $name, 'password' => self::PASSWORD]);
            $one = $helper->ask($who, $farmer, $ward, ['words' => $words, 'voice' => $voice, 'channel' => 'web']);
            $helper->think($one, true);
            DB::table('helper_questions')->where('id', $one->id)->update(['created_at' => now()->subHours($hours)]);

            return AiHelper\Question::findOrFail($one->id);
        };
        foreach ([['Gogo Maseko', 'How do I keep eggs clean?', 50, true], ['Zanele Khumalo', 'How deep does the seed of maize go?', 47, true], ['Nomsa Dlamini', 'My birds pant in the sun', 30, true], ['Jabu Ndlovu', 'When can I plant spinach?', 28, null], ['Bheki Mthembu', 'Fish come to the top of the pond', 27, null], ['Gogo Maseko', 'How often must I fetch the eggs?', 26, true]] as [$name, $words, $hours, $good]) {
            $one = $ask($name, $words, $hours);
            if ($good !== null) {
                $helper->helped($one, $good);
            }
        }
        $goats = $ask('Jabu Ndlovu', 'What do goats eat in winter?', 46);
        $helper->reply($sipho, $goats, 'Hay, dry leaves and branches. Give clean water, and keep the feed dry.');
        $ducks = $ask('Nomsa Dlamini', 'May ducks and hens live together?', 44);
        $helper->reply($sipho, $ducks, 'Better not. Ducks make the floor wet, and a wet floor makes hens sick.');
        AiHelper\Answer::create(['question' => ['en' => 'May ducks and hens live together?'], 'text' => ['en' => 'Better not. Ducks make the floor wet, and hens need a dry floor.'], 'picture' => 'duck', 'from_question' => $ducks->id, 'made_by' => $sipho->name, 'made_by_id' => $sipho->id, 'area_id' => Area::nation()->id, 'area_path' => Area::nation()->path, 'published_at' => now(), 'checked_by' => 'Demo']);
        AiHelper\Answer::create(['question' => ['en' => 'What do goats eat in winter?'], 'text' => ['en' => 'Hay, dry leaves and branches. Give clean water, and keep the feed dry.'], 'picture' => 'goat', 'from_question' => $goats->id, 'made_by' => $sipho->name, 'made_by_id' => $sipho->id, 'area_id' => Area::nation()->id, 'area_path' => Area::nation()->path]);
        $ask('Zanele Khumalo', 'My chickens are sick. Which medicine must I give?', 5);
        $ask('Bheki Mthembu', 'Can I keep bees next to the pond?', 3, false);
    }

    /** Five buyers, food from two regions, cars, bills, and some months before. */
    private function market(Area $region, Area $ward): void
    {
        if (Market\Buyer::exists()) {
            return;
        }
        $of = fn (string $role): User => User::where('email', "{$role}@example.com")->sole();
        [$kagiso, $johan, $clerk, $checker, $sello] = [$of('market-manager'), $of('approver-1'), $of('weighing-clerk'), $of('quality-checker'), $of('driver')];
        // The test of the app has a driver of its own.
        $bongani = User::firstOrCreate(['email' => 'second-driver@example.com'], ['name' => 'Bongani', 'phone' => '+27820000048', 'password' => self::PASSWORD]);
        Assignment::firstOrCreate(['user_id' => $bongani->id, 'role' => 'driver', 'area_id' => $region->id]);

        $crop = fn (string $key): string => 'crop:'.Crops\Crop::where('key', $key)->value('id');
        $eggs = 'eggs:'.Livestock\Kind::where('key', 'layers')->value('id');
        $sell = app(Market\SalePrices::class);
        foreach ([$crop('spinach') => [2200, 1700, 950], $crop('tomato') => [1900, 1450, 800], $crop('cabbage') => [1150, 900, 500], $crop('carrot') => [1450, 1100, 650], $crop('peach') => [2600, 1950, 1100], $eggs => [340, 280, 190]] as $product => [$a, $b, $c]) {
            $sell->ask($kagiso, $product, ['A' => $a, 'B' => $b, 'C' => $c], today());
            $sell->decide($johan, $product, true, null);
        }
        DB::table('market_prices')->update(['from_on' => today()->subDays(200)]);
        $sell->ask($kagiso, $crop('cabbage'), ['A' => 1250, 'B' => 950, 'C' => 550], today()->addDays(4));

        $buyers = [];
        foreach ([['Fresh Corner', 'shop', 'buyer', 'Fatima', '12 Market Street', 800000, 7], ['Sunrise School', 'school', 'buyer-2', 'Teacher Zodwa', 'School Road', 900000, 30], ['Mama Kitchen', 'kitchen', 'buyer-3', 'Mama Joy', '3 Station Street', 700000, 7], ['Hope Home', 'care', 'buyer-4', 'Sister Grace', 'Hill Road 8', 500000, 14], ['Ubuntu Foods', 'super', 'buyer-5', 'Naledi', 'Big Mall, gate 4', 2500000, 3]] as $n => [$name, $kind, $mail, $who, $address, $limit, $days]) {
            $person = User::firstOrCreate(['email' => "{$mail}@example.com"], ['name' => $who, 'phone' => '+2782000008'.$n, 'password' => self::PASSWORD]);
            $person->update(['name' => $who]);
            Assignment::firstOrCreate(['user_id' => $person->id, 'role' => 'buyer', 'area_id' => Area::nation()->id]);
            $buyers[$name] = Market\Buyer::create(['name' => $name, 'kind' => $kind, 'phone' => $person->phone, 'address' => $address, 'area_id' => $n === 4 ? $region->id : $ward->id, 'area_path' => $n === 4 ? $region->path : $ward->path, 'days' => $days, 'limit_cents' => $limit, 'limit_by' => 'Johan', 'by_name' => $kagiso->name]);
            $buyers[$name]->people()->attach($person->id);
        }
        app(Market\Buyers::class)->askLimit($kagiso, $buyers['Hope Home'], 900000);

        // Food comes over the scale, as on every other day.
        $scale = app(Weighing\Scale::class);
        $bring = function (string $where, array $who, string $product, array $crates, string $grade = 'A') use ($scale, $clerk, $checker): Market\Offer {
            $there = Area::where('level', 'ward')->where('name', $where)->sole();
            foreach ($who as $name) {
                $scale->grade($checker, $scale->weigh($clerk, Farmer::where('name', "{$name} of {$where}")->sole(), ['product' => $product, 'crates' => $crates, 'tare' => 0], now()), $grade, $grade === 'C' ? 'small' : null);
            }
            Weighing\CountWeights::count($there, today()->toDateString());

            return Market\Offer::findOrFail($scale->load($clerk, $there, null, $product, $grade)->number);
        };
        $orders = app(Market\Orders::class);
        $cars = app(Market\Drives::class);
        $want = fn (string $product, int $amount, string $grade = 'A', int $off = 0): array => ['product' => $product, 'grade' => $grade, 'amount' => $amount, 'off' => $off];
        $sign = 'M30 80L50 40L70 85L95 45L120 80L150 50L185 78L230 60L270 66';
        $brings = function (User $driver, array $some) use ($cars, $kagiso, $sign): void {
            $car = $cars->plan($kagiso, ['driver' => $driver->id, 'day' => $some[0]->day->toDateString(), 'car' => 'White van', 'orders' => array_column($some, 'id')]);
            foreach ($cars->loads($car) as $one) {
                $cars->load($driver, $car, $one['number'], $one['amount']);
            }
            foreach ($some as $one) {
                $cars->hand($driver, $one->refresh(), ['lines' => [], 'proof' => 'sign', 'name' => $one->buyer->people()->value('name'), 'sign' => $sign]);
            }
        };

        Carbon::setTestNow(today()->subDays(12)->setTime(9, 0));
        $bring('Ward 61', ['Amina', 'Blessing', 'Connie'], $crop('cabbage'), [38, 41, 36]);
        $bring('Ward 62', ['Amina', 'David'], $crop('tomato'), [24, 27, 22]);
        $day = today()->addDay();
        $old = [$orders->book($buyers['Ubuntu Foods']->people()->first(), $buyers['Ubuntu Foods'], [$want($crop('cabbage'), 220), $want($crop('tomato'), 60)], $day), $orders->book($buyers['Fresh Corner']->people()->first(), $buyers['Fresh Corner'], [$want($crop('cabbage'), 80), $want($crop('tomato'), 40)], $day)];
        Carbon::setTestNow($day->copy()->setTime(10, 30));
        $brings($sello, $old);
        // This one is paid. The bank file of the demo knows nothing about it.
        $old[1]->refresh()->income?->update(['state' => 'paid']);

        Carbon::setTestNow();
        Carbon::setTestNow(today()->subDays(2)->setTime(9, 0));
        $bring('Ward 61', ['David', 'Esther', 'Frans'], $crop('spinach'), [26, 24, 28]);
        $bring('Ward 62', ['Blessing', 'Connie'], $crop('carrot'), [33, 35, 31, 30]);
        $bring('Ward 81', ['Amina', 'Blessing'], $crop('tomato'), [25, 26, 23], 'B');
        $day = today()->addDay();
        $some = array_map(fn (string $name) => $orders->book($buyers[$name]->people()->first(), $buyers[$name], [$want($crop('spinach'), 25), $want($crop('carrot'), 30)], $day), ['Fresh Corner', 'Sunrise School', 'Mama Kitchen']);
        Carbon::setTestNow($day->copy()->setTime(9, 30));
        $bring('Ward 61', ['Amina', 'Connie'], $crop('cabbage'), [40, 39, 42, 37]);
        $app = [$orders->book($buyers['Hope Home']->people()->first(), $buyers['Hope Home'], [$want($crop('spinach'), 20), $want($crop('carrot'), 15)], today()->addDay()), $orders->book($buyers['Ubuntu Foods']->people()->first(), $buyers['Ubuntu Foods'], [$want($crop('cabbage'), 60), $want($crop('tomato'), 40, 'B')], today()->addDay())];
        $brings($sello, $some);
        $more = [$orders->book($buyers['Sunrise School']->people()->first(), $buyers['Sunrise School'], [$want($crop('cabbage'), 30)], today()->addDay()), $orders->book($buyers['Mama Kitchen']->people()->first(), $buyers['Mama Kitchen'], [$want($crop('cabbage'), 20), $want($crop('tomato'), 10, 'B')], today()->addDay(), 'The door is behind the shop')];

        Carbon::setTestNow();
        // In the morning, but never later than now: the history stays in order.
        Carbon::setTestNow(today()->setTime(7, 0)->min(now()));
        foreach ([$app, $more] as $n => $all) {
            $cars->plan($kagiso, ['driver' => $bongani->id, 'day' => today()->toDateString(), 'car' => $n === 0 ? 'Blue truck' : 'White van', 'orders' => array_column($all, 'id')]);
        }
        foreach ([['Ward 61', ['Blessing', 'David'], 'spinach', [27, 25, 29]], ['Ward 62', ['Esther', 'Frans'], 'tomato', [26, 28, 24, 27]], ['Ward 81', ['Connie', 'David'], 'cabbage', [41, 38, 40]], ['Ward 82', ['Amina', 'Blessing', 'Connie'], 'carrot', [32, 34, 30]]] as [$where, $who, $key, $crates]) {
            $bring($where, $who, $crop($key), $crates);
        }
        $bring('Ward 82', ['David'], $crop('tomato'), [25, 21], 'C');
        $bring('Ward 11', ['Anele', 'Bafana', 'Cebile'], $eggs, [300, 240, 270]);
        app(Market\Stock::class)->night();
        // It must go soon, so it is cheaper.
        $last = Market\Offer::where('product', $crop('spinach'))->where('left', '>', 0)->orderBy('good_until')->firstOrFail();
        $last->update(['good_until' => today()->addDay()]);
        app(Market\Stock::class)->cheaper($kagiso, $last, 30);
        foreach ([['Hope Home', 'cabbage', 40], ['Ubuntu Foods', 'carrot', 60]] as [$name, $key, $amount]) {
            $orders->book($buyers[$name]->people()->first(), $buyers[$name], [$want($crop($key), $amount)], today()->addDay());
        }
        foreach ([['Fresh Corner', 'spinach', 20, 1], ['Fresh Corner', 'tomato', 15, 4], ['Sunrise School', 'cabbage', 40, 1], ['Mama Kitchen', 'carrot', 25, 2]] as [$name, $key, $amount, $weekday]) {
            Market\Standing::create(['buyer_id' => $buyers[$name]->id, 'product' => $crop($key), 'grade' => 'A', 'amount' => $amount, 'weekday' => $weekday, 'by_name' => $name]);
        }
        $claim = $some[0]->refresh()->lines()->where('name', 'Carrots')->first() ?? $some[0]->lines()->firstOrFail();
        app(Market\Claims::class)->ask($buyers['Fresh Corner']->people()->firstOrFail(), $some[0], ['line' => $claim->id, 'amount' => 4, 'words' => 'Four kilos were soft'], null);
        $this->contracts($buyers, $crop, $kagiso, $johan);
        Carbon::setTestNow();

        // The months before, only as sums. There are no orders behind them.
        foreach (Area::where('level', 'ward')->orderBy('name')->get() as $n => $one) {
            foreach ([['spinach', 2200, 1400], ['cabbage', 1150, 700], ['tomato', 1900, 1200], ['carrot', 1450, 900]] as $m => [$key, $price, $cost]) {
                DB::table('market_months')->insertOrIgnore(array_map(function (int $back) use ($one, $n, $m, $key, $price, $cost, $crop): array {
                    $sold = 120 + ($n * 37 + $m * 53 + $back * 29) % 160 + (5 - $back) * 35;
                    $thrown = 4 + ($n + $back * 3 + $m) % 12 + $back * 2;

                    return ['month' => today()->startOfMonth()->subMonths($back)->toDateString(), 'area_id' => $one->id, 'area_path' => $one->path, 'product' => $crop($key), 'offered' => $sold + $thrown + 14, 'sold' => $sold, 'refused' => 3, 'given' => 11, 'thrown' => $thrown, 'cents' => $sold * $price, 'cost' => $sold * $cost];
                }, [5, 4, 3, 2, 1]));
            }
        }
    }

    /**
     * Food for months, a shop that wants to join, a charity, and what another market pays.
     *
     * @param  array<string, Market\Buyer>  $buyers
     * @param  \Closure(string): string  $crop
     */
    private function contracts(array $buyers, \Closure $crop, User $kagiso, User $johan): void
    {
        $contracts = app(Market\Contracts::class);
        $boss = fn (string $name): User => $buyers[$name]->people()->firstOrFail();
        $want = fn (string $name, string $key, int $amount, int $weekday, int $weeks): Market\Contract => $contracts->want($boss($name), $buyers[$name], ['product' => $crop($key), 'grade' => 'A', 'amount' => $amount, 'weekday' => $weekday, 'from' => today()->addDays(8)->toDateString(), 'to' => today()->addWeeks($weeks)->toDateString()]);
        $price = function (Market\Contract $one, int $cents) use ($contracts, $kagiso, $johan): Market\Contract {
            $contracts->price($kagiso, $one, $cents);
            $contracts->decide($johan, $one, true, null);

            return $one;
        };
        app(Market\Joining::class)->addPlace($boss('Sunrise School'), $buyers['Sunrise School'], ['name' => 'Kitchen of the small ones', 'address' => 'Church Road 2', 'area' => $buyers['Sunrise School']->area_id]);
        $contracts->answer($boss('Ubuntu Foods'), $price($want('Ubuntu Foods', 'cabbage', 40, 2, 14), 1050), true);
        $contracts->answer($boss('Hope Home'), $price($want('Hope Home', 'spinach', 30, 4, 20), 1900), true);
        // Each screen size of the tests has a price that waits for its answer.
        foreach ([['Fresh Corner', 'tomato', 30, 3], ['Sunrise School', 'carrot', 60, 1], ['Mama Kitchen', 'spinach', 25, 5]] as [$name, $key, $amount, $weekday]) {
            $price($want($name, $key, $amount, $weekday, 16), 1700);
        }
        $want('Ubuntu Foods', 'tomato', 120, 1, 26);

        $join = app(Market\Joining::class);
        $join->join(['name' => 'Kasi Fruits', 'kind' => 'street', 'person' => 'Bongi', 'phone' => '+27820000890', 'address' => 'Taxi rank, stall 7', 'area' => $buyers['Ubuntu Foods']->area_id]);
        $hands = $join->join(['name' => 'Hands of Hope', 'kind' => 'charity', 'person' => 'Pastor Themba', 'phone' => '+27820000891', 'address' => 'Mission Road 1', 'area' => $buyers['Ubuntu Foods']->area_id, 'charity' => 'EXAMPLE-000']);
        $charity = Market\Buyer::where('name', 'Hands of Hope')->sole();
        $join->decide($kagiso, $charity, true, null);
        $charity->refresh()->update(['asks_cents' => null, 'asks_by_id' => null, 'asks_by' => null, 'asks_at' => null]);
        app(Market\Gifts::class)->check($kagiso, $charity, 'EXAMPLE-000');
        foreach (['spinach' => 2050, 'tomato' => 1780, 'cabbage' => 980] as $key => $cents) {
            DB::table('market_elsewhere')->insert(['id' => Str::uuid7()->toString(), 'product' => $crop($key), 'place' => 'City market (invented)', 'cents' => $cents, 'day' => today()->subDay()->toDateString(), 'by_name' => $kagiso->name, 'created_at' => now(), 'updated_at' => now()]);
        }
        // Every page says that it is an example, and it never runs in production.
        app(Settings::class)->put('market.pay-example', true);
    }

    /** Three more wards to compare: a good one, one to watch, and one that needs help. */
    private function wards(Area $region, Area $ward): void
    {
        if (Visits\Visit::exists()) {
            return;
        }
        $rounds = app(Visits\Rounds::class);
        $officer = User::where('email', 'field-officer@example.com')->sole();
        $boss = User::where('email', 'ward-manager@example.com')->sole();
        $find = fn (string $name): Farmer => Farmer::where('name', $name)->where('area_id', $ward->id)->with('area')->sole();
        Farmer::whereKey($find('Thandi')->id)->update(['latitude' => -28.301, 'longitude' => 31.402]);
        Farmer::whereKey($find('Bheki Mthembu')->id)->update(['latitude' => -28.322, 'longitude' => 31.431]);
        $rounds->visit($officer, $find('Thandi'), ['state' => 'good', 'about' => ['crops', 'advice'], 'note' => 'The spinach looks strong'], now()->subDays(4));
        $rounds->visit($officer, $find('Gogo Maseko'), ['state' => 'watch', 'about' => ['animals'], 'next' => today()->toDateString()], now()->subDays(7));
        $rounds->visit($officer, $find('Bheki Mthembu'), ['state' => 'good', 'about' => ['water']], now()->subDays(45));
        $rounds->give($boss, $ward, ['kind' => 'visit', 'for' => $officer->id, 'farmer' => $find('Jabu Ndlovu')->id, 'due' => today()->addDay()->toDateString(), 'words' => 'Look at the peach trees']);
        $rounds->give($boss, $ward, ['kind' => 'repair', 'for' => $officer->id, 'due' => today()->toDateString(), 'words' => 'The gate behind the school']);
        $late = $rounds->give($boss, $ward, ['kind' => 'other', 'for' => $officer->id, 'due' => today()->toDateString(), 'words' => 'Count the empty crates']);
        $late->update(['due_on' => today()->subDays(2)]);

        $names = ['Anele', 'Bafana', 'Cebile', 'Duduzile', 'Enhle', 'Fikile', 'Gugu', 'Hlengiwe', 'Innocent', 'Jabulani', 'Khethiwe', 'Lungile', 'Mandla', 'Nonhlanhla'];
        $all = ['photo' => false, 'place' => true, 'messages' => true, 'share' => false];
        // ward => [field officers, manager, farmers, how many were visited, how many answered everything]
        foreach (['Ward 11' => [1, 'Nokuthula', 8, 7, 8], 'Ward 31' => [1, 'Mxolisi', 14, 3, 5], 'Ward 44' => [0, null, 9, 6, 9]] as $name => [$officers, $manager, $farmers, $visited, $asked]) {
            $there = Area::where('parent_id', $region->id)->where('name', $name)->sole();
            foreach (array_filter(['ward-manager' => $manager, 'field-officer' => $officers > 0 ? 'Officer of '.$name : null]) as $role => $who) {
                $person = User::firstOrCreate(['email' => $role.'-'.Str::slug($name).'@example.com'], ['name' => $who, 'phone' => '+2783000'.substr($name, 5).($role === 'field-officer' ? '01' : '02'), 'password' => self::PASSWORD]);
                Assignment::firstOrCreate(['user_id' => $person->id, 'role' => $role, 'area_id' => $there->id]);
            }
            foreach (array_slice($names, 0, $farmers) as $n => $who) {
                $farmer = app(Farmers::class)->add($officer, $there, [
                    'name' => "{$who} of {$name}", 'farms' => [Farmer::FARMS[$n % 6]], 'face' => $n % 8, 'latitude' => -28.4 - ($n * 7 % 11) / 100, 'longitude' => 31.5 + ($n * 5 % 13) / 100,
                ], $n < $asked ? $all : ['place' => true])->load('area');
                if ($name === 'Ward 11' && $n < 6) {
                    app(Training::class)->learn($officer, $farmer, Lesson::where('key', 'clean-harvest')->sole(), [0, 1, 0], now());
                }
                if ($n < $visited) {
                    $rounds->visit($officer, $farmer, ['state' => $n === 1 && $name === 'Ward 31' ? 'help' : 'good', 'about' => ['crops'], 'note' => $n === 1 ? 'The well is dry' : null], now()->subDays($n + 2));
                }
            }
        }
        $this->nation($officer);
        foreach (Area::where('level', 'ward')->get() as $one) {
            Dashboards\CountWard::count($one, app(WardParts::class));
        }
    }

    /** The rest of an invented nation, so that there is something to compare on every level. */
    private function nation(User $officer): void
    {
        $crops = Crops\Crop::whereIn('key', ['spinach', 'cabbage', 'tomato', 'carrot'])->get()->keyBy('key');
        $farm = app(Crops\Farm::class);
        $clean = Lesson::where('key', 'clean-harvest')->sole();
        $names = ['Amina', 'Blessing', 'Connie', 'David', 'Esther', 'Frans'];
        // province => region => ward => how many of six farmers were visited
        foreach (['KwaZulu-Natal' => ['Region 6' => ['Ward 61' => 6, 'Ward 62' => 5], 'Region 8' => ['Ward 81' => 4, 'Ward 82' => 5]], 'Gauteng' => ['Region 1' => ['Ward 101' => 6, 'Ward 102' => 6]], 'Limpopo' => ['Region 3' => ['Ward 301' => 1, 'Ward 302' => 2]]] as $province => $regions) {
            $above = Area::where('level', 'province')->where('name', $province)->sole();
            if ($province !== 'KwaZulu-Natal') {
                $manager = User::firstOrCreate(['email' => 'provincial-'.Str::slug($province).'@example.com'], ['name' => $province === 'Gauteng' ? 'Lesedi' : 'Tshepo', 'phone' => '+2783000900'.strlen($province), 'password' => self::PASSWORD]);
                Assignment::firstOrCreate(['user_id' => $manager->id, 'role' => 'provincial-manager', 'area_id' => $above->id]);
            }
            foreach ($regions as $region => $wards) {
                $there = Area::where('parent_id', $above->id)->where('name', $region)->first() ?? $above->addBelow($region);
                foreach ($wards as $name => $visited) {
                    $ward = $there->addBelow($name);
                    foreach ($names as $n => $who) {
                        $farmer = app(Farmers::class)->add($officer, $ward, ['name' => "{$who} of {$name}", 'farms' => ['vegetables'], 'face' => $n], ['photo' => false, 'place' => false, 'messages' => true, 'share' => $n % 2 === 0])->load('area');
                        $farm->plant($officer, $farmer, $crops->values()[$n % 4], ['planted_on' => today()->subDays(20 + $n * 6)->toDateString(), 'plants' => 150 + 40 * $n]);
                        if ($n < $visited) {
                            app(Training::class)->learn($officer, $farmer, $clean, [0, 1, 0], now());
                            app(Visits\Rounds::class)->visit($officer, $farmer, ['state' => 'good', 'about' => ['crops']], now()->subDays($n + 1));
                        }
                    }
                }
            }
        }
        foreach (Area::where('level', 'ward')->orderBy('name')->get() as $n => $ward) {
            if ($ward->name !== 'Ward 12') {
                // What was brought in the last weeks, only as sums. There are no slips behind it.
                foreach (['spinach' => 70, 'cabbage' => 110, 'tomato' => 45] as $key => $kg) {
                    DB::table('ward_weights')->insert(array_map(fn (int $ago): array => [
                        'area_id' => $ward->id, 'area_path' => $ward->path, 'day' => today()->subDays($ago)->toDateString(), 'product' => 'crop:'.$crops[$key]->id, 'name' => $crops[$key]->name['en'], 'picture' => $crops[$key]->picture, 'unit' => 'kg',
                        'good' => $kg + ($n * 13 + $ago) % 40, 'refused' => ($n + $ago) % 9, 'waiting' => 0, 'slips' => 3,
                    ], [9, 16, 23, 30]));
                }
                foreach ([9, 16, 23, 30] as $ago) {
                    Weighing\CountWeights::month($ward->id, today()->subDays($ago)->toDateString());
                }
            }
            app(Crops\CountHarvest::class)->count($ward);
        }
        foreach (['spinach' => 9500, 'cabbage' => 7000, 'tomato' => 9000] as $key => $kg) {
            Dashboards\Plan::create([
                'area_id' => Area::nation()->id, 'product' => 'crop:'.$crops[$key]->id, 'name' => $crops[$key]->name['en'], 'picture' => $crops[$key]->picture, 'unit' => 'kg',
                'from_on' => today()->subMonth()->startOfMonth()->toDateString(), 'to_on' => today()->addMonths(3)->endOfMonth()->toDateString(), 'amount' => $kg, 'set_by' => 'Ayanda',
            ]);
        }
    }

    /** Messages that were not really sent, weeks that wards sent, months that were kept, and what is wrong now. */
    /** A car that came back yesterday, one for today, and wishes that wait. */
    /** One list that is paid, with one payment that came back, and one that waits for the second person. */
    private function money(Area $ward): void
    {
        if (Payments\Price::exists()) {
            return;
        }
        // The example answers by itself, moves no money, and never runs in production.
        app(Settings::class)->put('payments.example', true);
        // At once, without the worker. Only for the adding up: an SMS waits for the day, and waiting needs a real queue.
        $now = function (\Closure $do): mixed {
            $queue = config('queue.default');
            config(['queue.default' => 'sync']);
            try {
                return $do();
            } finally {
                config(['queue.default' => $queue]);
            }
        };
        $of = fn (string $role): User => User::where('email', "{$role}@example.com")->sole();
        [$lerato, $boss, $officer, $manager] = [$of('finance-manager'), $of('approver-1'), $of('field-officer'), $of('ward-manager')];
        $find = fn (string $name): Farmer => Farmer::where('name', $name)->where('area_id', $ward->id)->sole();
        $crop = fn (string $key): string => 'crop:'.Crops\Crop::where('key', $key)->value('id');
        $prices = app(Payments\Prices::class);
        $eggs = 'eggs:'.Livestock\Kind::where('key', 'layers')->value('id');
        foreach ([$crop('spinach') => [1400, 1100, 600], $crop('tomato') => [1200, 900, 500], $crop('cabbage') => [700, 550, 300], $crop('carrot') => [900, 700, 400], $crop('peach') => [1600, 1200, 700], $eggs => [220, 180, 120]] as $product => [$a, $b, $c]) {
            $prices->ask($lerato, $product, ['A' => $a, 'B' => $b, 'C' => $c], today()->subDays(60));
            $prices->decide($boss, $product, true, null);
        }
        $prices->ask($lerato, $crop('spinach'), ['A' => 1550, 'B' => 1200, 'C' => 650], today()->addDays(3));

        // The first list is from before.
        Carbon::setTestNow(now()->subDays(18));
        // None of these numbers belongs to anybody.
        $ways = app(Payments\Ways::class);
        $way = fn (string $name, string $kind, string $number, ?string $bank = null, bool $yes = true) => tap($ways->ask($officer, $find($name), ['kind' => $kind, 'bank' => $bank, 'number' => $number, 'holder' => $name]), fn (Payments\PayWay $one) => $yes && $ways->decide($manager, $one, true, null));
        $way('Thandi', 'bank', '0000001234', 'capitec');
        $way('Gogo Maseko', 'cash', '+27820000105');
        $way('Bheki Mthembu', 'bank', '0000005599', 'fnb');
        $way('Nomsa Dlamini', 'shap', '+27820000106');

        $scale = app(Weighing\Scale::class);
        foreach ([['Thandi', 'carrot', [22.5, 18], 6, 'A'], ['Thandi', 'peach', [31], 4, 'B'], ['Gogo Maseko', 'spinach', [26], 5, 'A'], ['Nomsa Dlamini', 'tomato', [44, 39.5], 4, 'A'], ['Bheki Mthembu', 'spinach', [12.5], 3, 'B']] as [$name, $key, $crates, $ago, $grade]) {
            $scale->grade($of('quality-checker'), $scale->weigh($of('weighing-clerk'), $find($name), ['product' => $crop($key), 'crates' => $crates, 'tare' => 1.5], now()->subDays($ago)), $grade, null);
            Weighing\CountWeights::count($ward, today()->subDays($ago)->toDateString());
        }
        $backs = app(Payments\Backs::class);
        $backs->say($officer, $backs->ask($lerato, $find('Nomsa Dlamini'), ['what' => 'Two bags of chicken feed', 'rand' => 480, 'part' => 20]), true, 'sign', 'M30 80L50 40L70 85L95 45L120 80L150 50L185 78L230 60L270 66');

        $runs = app(Payments\Runs::class);
        $first = $now(fn () => $runs->start($lerato, $ward, ['name' => 'Payment of '.today()->isoFormat('D MMM'), 'until' => today()->toDateString(), 'how' => 'service']));
        $runs->ask($lerato, $first->refresh());
        // Nobody can type the 6 numbers here, so the demo says yes by itself.
        $first->refresh()->update(['state' => 'sending', 'agreed_by' => $boss->name, 'agreed_at' => now()]);
        event(new Payments\RunMoved($first, Payments\RunMoved::AGREED));
        $runs->send($first, $ward->id);
        Carbon::setTestNow();
        $way('Zanele Khumalo', 'bank', '0000007731', 'nedbank', yes: false);
        $number = fn (string $name): Payments\Payment => Payments\Payment::where('farmer_id', $find($name)->id)->firstOrFail();
        $runs->question($officer, $number('Gogo Maseko'), 'She thinks that there was one more crate');

        $second = $now(fn () => $runs->start($lerato, $ward, ['name' => 'Payment of '.today()->isoFormat('D MMM'), 'until' => today()->toDateString(), 'how' => 'service']));
        $runs->ask($lerato, $second->refresh());
        $backs->ask($lerato, $find('Thandi'), ['what' => 'One bag of seed', 'rand' => 120, 'part' => 10]);
        Payments\CountMoney::count($ward->id);
        app()->call([new Alerts\FindAlerts, 'handle']);
    }

    /** Four pots, a statement of the bank, costs with a receipt, and budgets. The numbers of the accounts belong to nobody. */
    private function accounts(Area $region, Area $ward): void
    {
        if (Budgets\BankAccount::exists()) {
            return;
        }
        $of = fn (string $role): User => User::where('email', "{$role}@example.com")->sole();
        [$lerato, $boss, $officer, $driver, $manager] = [$of('finance-manager'), $of('approver-1'), $of('field-officer'), $of('driver'), $of('ward-manager')];
        $bank = app(Budgets\Bank::class);
        $costs = app(Budgets\Costs::class);
        $account = [];
        foreach (['farmers' => '1001', 'income' => '1002', 'costs' => '1003', 'duties' => '1004'] as $pot => $last) {
            $account[$pot] = $bank->addAccount($lerato, ['name' => 'Example Bank', 'pot' => $pot, 'number' => $last]);
        }
        $nation = Area::nation();
        $season = Budgets\Budgets::seasons()[0]['key'];
        $budgets = app(Budgets\Budgets::class);
        foreach ([[$nation, '', 6000000], [$region, '', 2500000], [$ward, '', 1200000], [$ward, 'fuel', 300000], [$ward, 'food', 600000], [$ward, 'feed', 150000]] as [$area, $kind, $cents]) {
            $budgets->decide($boss, $budgets->ask($lerato, $area, $kind, $season, $cents), true, null);
        }
        $budgets->ask($lerato, $ward, 'repair', $season, 200000);

        $write = fn (User $who, string $kind, string $what, int $cents, int $ago, bool $seen = true, string $paid = 'company') => $costs->write($who, $who->is($driver) ? $region : $ward, ['kind' => $kind, 'what' => $what, 'cents' => $cents, 'day' => today()->subDays($ago)->toDateString(), 'paid' => $paid], $seen ? $this->paper(strtoupper($what), number_format($cents / 100, 2, ',', ' ')) : null);
        $diesel = $write($officer, 'fuel', 'Diesel for the visits', 18000, 9);
        $crates = $write($manager, 'tools', 'Ten crates', 60000, 8);
        $costs->decide($boss, $crates, true, null);
        $fuel = $write($driver, 'fuel', 'Diesel for the car', 21500, 6);
        foreach ([14, 12, 5, 3] as $ago) {
            $write($officer, 'fuel', 'Diesel for the visits', 15000 + $ago * 100, $ago);
        }
        $write($officer, 'repair', 'New tyre', 145000, 2, paid: 'own');
        $write($officer, 'training', 'Food for the training day', 62000, 1, seen: false);
        $write($manager, 'tools', 'Water pump for the nursery', 1850000, 1);

        $incomes = app(Budgets\Incomes::class);
        $sale = $incomes->write($lerato, $region, ['kind' => 'sale', 'who' => 'Fresh Corner', 'what' => 'Spinach and carrots', 'cents' => 860000, 'day' => today()->subDays(7)->toDateString()]);
        $incomes->write($lerato, $region, ['kind' => 'sale', 'who' => 'School kitchen', 'what' => 'Cabbage', 'cents' => 124000, 'day' => today()->subDays(2)->toDateString()]);
        $incomes->write($lerato, $nation, ['kind' => 'grant', 'who' => 'Example Fund', 'what' => 'Seed for young farmers', 'cents' => 2500000, 'day' => today()->subDays(10)->toDateString()]);

        // What the bank says. Most of it explains itself by our numbers.
        $read = function (Budgets\BankAccount $one, int $opening, array $lines) use ($lerato): void {
            $text = "Date,Description,Amount,Balance\n";
            foreach ($lines as [$ago, $words, $cents]) {
                $opening += $cents;
                $text .= today()->subDays($ago)->toDateString().",{$words},".number_format($cents / 100, 2, '.', '').','.number_format($opening / 100, 2, '.', '')."\n";
            }
            Storage::put("statements/demo-{$one->pot}.csv", $text);
            $file = Budgets\BankFile::create(['account_id' => $one->id, 'name' => "{$one->pot}.csv", 'print' => hash('sha256', $text), 'path' => "statements/demo-{$one->pot}.csv", 'by_name' => $lerato->name]);
            app(Budgets\Bank::class)->read($file->refresh());
        };
        $paid = Payments\Payment::where('state', 'paid')->orderBy('number')->get();
        $read($account['farmers'], 1500000, [...$paid->map(fn (Payments\Payment $one): array => [4, $one->number, -$one->net])->all(), [3, 'MONTHLY ACCOUNT FEE', -6500]]);
        $read($account['income'], 400000, [[5, "{$sale->number} FRESH CORNER", 860000], [1, 'CASH DEPOSIT BRANCH 12', 35000]]);
        $read($account['costs'], 2200000, [[9, 'FUEL STATION 88', -$diesel->cents], [7, $crates->number, -$crates->cents], [5, 'FUEL STATION 12', -$fuel->cents], [2, 'CARD 5521 HARDWARE', -38900], [1, 'SERVICE FEE', -4200]]);
        $read($account['duties'], 2500000, [[2, 'TAX PAYMENT', -310000]]);
        app(Budgets\Moves::class)->ask($lerato, ['from' => 'income', 'to' => 'farmers', 'cents' => 500000, 'reason' => 'For the food of the next two weeks']);
        app()->call([new Alerts\FindAlerts, 'handle']);
    }

    /** A receipt that nobody takes for a real one. */
    private function paper(string $shop, string $rand): string
    {
        $picture = imagecreatetruecolor(700, 900);
        imagefill($picture, 0, 0, (int) imagecolorallocate($picture, 250, 250, 246));
        $ink = (int) imagecolorallocate($picture, 40, 50, 45);
        foreach ([[$shop, 130], ['EXAMPLE RECEIPT', 200], ['2027', 260], ['TOTAL  R '.$rand, 420], ['THANK YOU', 560]] as [$words, $y]) {
            $small = imagecreatetruecolor(strlen($words) * 9 + 2, 16);
            imagefill($small, 0, 0, (int) imagecolorallocate($small, 250, 250, 246));
            imagestring($small, 5, 1, 0, $words, (int) imagecolorallocate($small, 40, 50, 45));
            imagecopyresized($picture, $small, 90, $y, 0, 0, imagesx($small) * 3, 48, imagesx($small), 16);
        }
        foreach ([340, 350, 500] as $y) {
            imageline($picture, 80, $y, 620, $y, $ink);
        }
        ob_start();
        imagejpeg($picture, null, 80);
        $path = 'costs/'.Str::uuid7().'.jpg';
        Storage::put($path, (string) ob_get_clean());

        return $path;
    }

    /** What waits for a yes, an audit that goes on, and the first seals of the change history. */
    private function audit(Area $region, Area $ward): void
    {
        if (Approvals\Audit::exists()) {
            return;
        }
        $of = fn (string $role): User => User::where('email', "{$role}@example.com")->sole();
        // From R 15 000 on two people must agree. The water pump shows it.
        app(Settings::class)->put('yes.twice', 1500000);

        $far = Area::where('parent_id', $region->id)->where('name', 'Ward 44')->sole();
        $tumi = User::firstOrCreate(['email' => 'third-ward-manager@example.com'], ['name' => 'Tumi', 'phone' => '+27820000046', 'password' => self::PASSWORD]);
        Assignment::firstOrCreate(['user_id' => $tumi->id, 'role' => 'ward-manager', 'area_id' => $far->id]);
        $zandile = User::firstOrCreate(['email' => 'eighth-officer@example.com'], ['name' => 'Zandile', 'phone' => '+27820000047', 'password' => self::PASSWORD]);
        Assignment::firstOrCreate(['user_id' => $zandile->id, 'role' => 'field-officer', 'area_id' => $far->id]);
        $costs = app(Budgets\Costs::class);
        foreach ([['tools', 'New chain', 64000], ['repair', 'New wheel', 82000]] as [$kind, $what, $cents]) {
            $costs->write($zandile, $far, ['kind' => $kind, 'what' => $what, 'cents' => $cents, 'day' => today()->toDateString(), 'paid' => 'own'], $this->paper(strtoupper($what), number_format($cents / 100, 2, ',', ' ')));
        }

        // Two people write down the same thing. That is a question for the auditor, and not a mistake yet.
        foreach (['Fence wire' => 450, 'Strong rope' => 310, 'Box of nails' => 190] as $what => $rand) {
            foreach ([$zandile, $tumi] as $who) {
                $costs->write($who, $far, ['kind' => 'tools', 'what' => $what, 'cents' => $rand * 100, 'day' => today()->subDay()->toDateString(), 'paid' => 'company'], $this->paper(strtoupper($what), "{$rand},00"));
            }
        }

        [$auditor, $boss, $lerato] = [$of('internal-auditor'), $of('ward-manager'), $of('finance-manager')];
        $audits = app(Approvals\Audits::class);
        $queue = config('queue.default');
        config(['queue.default' => 'sync']);
        $audit = $audits->open($auditor, $region, ['name' => 'Money in Region 7', 'from' => today()->subDays(40)->toDateString(), 'to' => today()->toDateString()]);
        foreach ([['payment', 10], ['cost', 10]] as [$kind, $many]) {
            $sample = $audits->sample($auditor, $audit, $kind, $many);
            $half = intdiv($sample->items()->count() + 1, 2);
            foreach ($sample->items()->limit($half)->get() as $one) {
                $audits->mark($auditor, $one->load('sample.audit'), true, null);
            }
        }
        $left = $audit->samples()->where('kind', 'cost')->sole()->items()->whereNull('ok')->first();
        if ($left !== null) {
            $audits->mark($auditor, $left->load('sample.audit'), false, 'The receipt cannot be read');
        }
        $finding = $audits->point($auditor, $audit, $boss, ['what' => 'finding', 'weight' => 2, 'title' => 'Some receipts cannot be read', 'words' => 'The photo is dark. Please take the photo in the light, and look at it before you send it.', 'due' => today()->addDays(7)->toDateString(), 'kind' => $left?->kind, 'about' => $left?->about]);
        $audits->answer($boss, $finding, 'You are right. I showed it to all field officers this morning.', null);
        $audits->point($auditor, $audit, $lerato, ['what' => 'proof', 'weight' => 1, 'title' => 'The contract with the fuel station', 'words' => 'We buy diesel there each week. Is there a fixed price?', 'due' => today()->addDays(4)->toDateString()]);
        app()->call([new Approvals\FindOdd, 'handle']);
        $seals = app(Seals::class);
        $seals->close(now()->subSecond());
        $seals->add();
        $seals->check();
        app()->call([new Alerts\FindAlerts, 'handle']);
        config(['queue.default' => $queue]);
    }

    private function giving(Area $ward): void
    {
        if (Distribution\Wish::exists()) {
            return;
        }
        $do = app(Distribution\Giving::class);
        $of = fn (string $role): User => User::where('email', "{$role}@example.com")->sole();
        [$boss, $officer, $driver] = [$of('nursery-manager'), $of('field-officer'), $of('driver')];
        $nursery = Nursery\Nursery::where('name', 'River nursery')->sole();
        $thing = fn (string $key): string => 'crop:'.Crops\Crop::where('key', $key)->value('id');
        $find = fn (string $name): Farmer => Farmer::where('name', $name)->where('area_id', $ward->id)->sole();
        $wish = fn (string $name, string $key, int $asked, int $weeks = 0) => $do->wish($officer, $find($name), $thing($key), today()->addWeeks($weeks)->toDateString(), $asked);
        $stop = fn (string $place, string $time): array => [['area' => $ward->id, 'place' => $place, 'time' => $time]];

        foreach (['Gogo Maseko' => 120, 'Nomsa Dlamini' => 200, 'Zanele Khumalo' => 150] as $name => $asked) {
            $wish($name, 'spinach', $asked);
        }
        $do->share($boss, $nursery, $thing('spinach'));
        $last = $do->plan($boss, $nursery, ['day' => today()->subDays(16)->toDateString(), 'driver' => $driver->id, 'car' => 'NUZ 4471', 'tell' => false, 'stops' => $stop('Clinic road', '09:00')]);
        foreach (Distribution\Allotment::whereIn('stop_id', $last->stops()->pluck('id'))->with('farmer')->get() as $n => $one) {
            $do->give($driver, $one, ['got' => $one->amount - ($n === 1 ? 10 : 0), 'broken' => $n === 1 ? 10 : 0, 'proof' => ['card', 'sign', 'other'][$n] ?? 'card', 'name' => $n === 2 ? 'Her daughter' : null, 'sign' => $n === 1 ? 'M30 80L50 40L70 85L95 45L120 80L150 50L185 78L230 60L270 66' : null], now()->subDays(16));
            $do->planted($officer, $one, today()->subDays(15));
            $do->died($officer, $one, [6, 30, 0][$n] ?? 0, 'dry');
        }
        $do->leaveStop($driver, $last->stops()->sole());

        foreach (['Thandi' => 150, 'Bheki Mthembu' => 300, 'Jabu Ndlovu' => 250] as $name => $asked) {
            $wish($name, 'spinach', $asked);
        }
        $do->share($boss, $nursery, $thing('spinach'));
        $do->plan($boss, $nursery, ['day' => today()->toDateString(), 'driver' => $driver->id, 'car' => 'NUZ 4471', 'tell' => true, 'stops' => $stop('Clinic road', '09:30')]);

        $goods = ['id' => (string) Str::uuid7(), 'name' => 'Chicken feed', 'unit' => 'bags', 'picture' => 'feed', 'created_at' => now(), 'updated_at' => now()];
        DB::table('goods')->insert($goods);
        DB::table('goods_stock')->insert(['nursery_id' => $nursery->id, 'goods_id' => $goods['id'], 'left' => 12]);
        app(Distribution\Things::class)->forget();
        $feed = "goods:{$goods['id']}";
        foreach (['Nomsa Dlamini', 'Gogo Maseko'] as $name) {
            $do->wish($officer, $find($name), $feed, today()->toDateString(), 2);
        }
        $do->share($boss, $nursery, $feed);
        $do->plan($boss, $nursery, ['day' => today()->toDateString(), 'driver' => $driver->id, 'car' => 'NUZ 4471', 'tell' => false, 'stops' => $stop('School gate', '13:00')]);
        $do->wish($officer, $find('Zanele Khumalo'), $feed, today()->toDateString(), 3);

        foreach (Farmer::where('area_path', 'like', $nursery->area_path.'%')->whereNotIn('name', ['Thandi', 'Bheki Mthembu', 'Jabu Ndlovu'])->whereNull('left_at')->whereNull('merged_into')->orderBy('number')->limit(28)->get() as $n => $farmer) {
            $do->wish($officer, $farmer, $thing('spinach'), today()->addWeek()->toDateString(), [80, 150, 400, 900][$n % 4]);
        }
        $wish('Thandi', 'tomato', 60, 5);
        $wish('Gogo Maseko', 'cabbage', 100, 6);
        foreach (Area::where('parent_id', $ward->parent_id)->pluck('id') as $one) {
            Distribution\CountGiving::count($one);
        }
    }

    private function nursery(Area $region, Area $ward, Area $next): void
    {
        if (Nursery\Nursery::exists()) {
            return;
        }
        app(Nursery\StartContent::class)->add();
        $crop = fn (string $key): Crops\Crop => Crops\Crop::where('key', $key)->sole();
        Nursery\Way::where('crop_id', '!=', $crop('pumpkin')->id)->update(['published_at' => now(), 'checked_by' => 'Demo']);
        $do = app(Nursery\Growing::class);
        $boss = User::where('email', 'nursery-manager@example.com')->sole();
        $worker = User::where('email', 'nursery-worker@example.com')->sole();
        $eyes = User::where('email', 'seedling-quality-officer@example.com')->sole();
        $home = $do->addNursery($boss, $region, 'River nursery');
        foreach (['warm' => ['Warm room', 120], 'tunnel' => ['Tunnel 1', 160], 'shade' => ['Shade cloth', 100], 'open' => ['Tree field', 600]] as $kind => [$name, $trays]) {
            $at[$kind] = $do->addPlace($boss, $home, ['name' => $name, 'kind' => $kind, 'trays' => $trays]);
        }
        foreach (['spinach' => ['SP-4471', 60000, 90], 'cabbage' => ['CB-2210', 40000, 88], 'tomato' => ['TM-0934', 20000, 85], 'onion' => ['ON-7718', 24000, 75], 'avocado' => ['AV-0107', 600, 75]] as $key => [$number, $seeds, $percent]) {
            $lot[$key] = $do->addLot($boss, $home, ['crop_id' => $crop($key)->id, 'number' => $number, 'supplier' => 'Example Seeds', 'seeds' => $seeds, 'percent' => $percent, 'best_before' => today()->addMonths(9)->toDateString()]);
        }
        $sow = fn (string $key, int $trays, int $days, string $where): Nursery\Batch => $do->sow($worker, $do->plan($boss, $home, $crop($key), ['trays' => $trays, 'day' => today()->subDays($days)->toDateString()]), ['lot' => $lot[$key]->id, 'place' => $at[$where]->id, 'trays' => $trays], today()->subDays($days));
        $good = array_fill_keys(Nursery\Growing::POINTS, true);

        $ready = $sow('spinach', 40, 38, 'shade');
        $do->count($worker, $ready, 7150, today()->subDays(29));
        $do->lose($worker, $ready, 210, 'dry', today()->subDays(15));
        $do->feed($worker, $ready, today()->subDays(6));
        $do->check($eyes, $ready, ['points' => $good, 'result' => 'yes']);
        $wait = $sow('cabbage', 30, 40, 'shade');
        $do->count($worker, $wait, 5240, today()->subDays(32));
        $do->feed($worker, $wait, today()->subDays(2));
        $half = $sow('spinach', 45, 20, 'tunnel');
        $do->count($worker, $half, 8020, today()->subDays(11));
        $do->feed($worker, $half, today()->subDays(7));
        $do->count($worker, $tomato = $sow('tomato', 24, 36, 'tunnel'), 2580, today()->subDays(24));
        $do->feed($worker, $tomato, today()->subDays(3));
        $sow('onion', 30, 13, 'warm');
        $sow('spinach', 35, 3, 'warm');
        $tree = $sow('avocado', 400, 290, 'open');
        $do->count($worker, $tree, 302, today()->subDays(225));
        $do->step($worker, $tree, 'graft', null, today()->subDays(47));
        $do->feed($worker, $tree, today()->subDays(12));
        $do->plan($boss, $home, $crop('cabbage'), ['trays' => 20, 'day' => today()->subDay()->toDateString()]);
        $do->plan($boss, $home, $crop('tomato'), ['trays' => 25, 'day' => today()->addDays(4)->toDateString()]);
        foreach ([$at['tunnel'], $at['open']] as $place) {
            $do->water($worker, $place, today()->subDay());
        }
        $do->water($worker, $at['warm'], today());

        $others = Area::where('parent_id', $region->id)->where('name', '!=', $ward->name)->orderBy('name')->get();
        foreach ([[$ward, 'spinach', 0, 3800], [$ward, 'cabbage', 1, 2600], [$ward, 'tomato', 2, 1200], [$others[0], 'spinach', 3, 7400], [$others[1], 'spinach', 4, 8600], [$others[0], 'cabbage', 8, 4200], [$others[1], 'tomato', 7, 3100], [$others[2], 'onion', 9, 9000]] as [$area, $key, $week, $plants]) {
            $do->need($boss, $area, $crop($key), today()->addWeeks($week)->toDateString(), $plants);
        }

        // The neighbours have more spinach than they need.
        $other = $do->addNursery($boss, $next, 'Hill nursery');
        $bench = $do->addPlace($boss, $other, ['name' => 'Tunnel A', 'kind' => 'tunnel', 'trays' => 200]);
        $seed = $do->addLot($boss, $other, ['crop_id' => $crop('spinach')->id, 'number' => 'SP-4502', 'seeds' => 40000, 'percent' => 90, 'best_before' => today()->addYear()->toDateString()]);
        $much = $do->sow($worker, $do->plan($boss, $other, $crop('spinach'), ['trays' => 90, 'day' => today()->subDays(10)->toDateString()]), ['lot' => $seed->id, 'place' => $bench->id, 'trays' => 90], today()->subDays(10));
        $do->count($worker, $much, 16200, today()->subDay());
        $do->water($worker, $bench, today());
        $do->need($boss, $next, $crop('spinach'), today()->addWeeks(4)->toDateString(), 8000);
    }

    private function office(Area $region, Area $ward): void
    {
        if (Messages\Message::query()->exists()) {
            return;
        }
        // The example answers at once and by itself. It never runs in production.
        app(Settings::class)->put('messages.example', true);
        app(Settings::class)->put('messages.price', 25);
        app(Settings::class)->put('reports.since', Alerts\Reports::week()->toDateString());
        $queue = config('queue.default');
        config(['queue.default' => 'sync']);
        $boss = User::where('email', 'ward-manager@example.com')->sole();
        $messages = app(Messages\Messages::class);
        // Without a person and "urgent", so that the demo has it at once, also on a Sunday.
        $sent = $messages->write(null, $ward, ['topic' => 'harvest', 'farms' => [], 'texts' => ['en' => 'We buy spinach on Friday from 08:00 at the school. Bring your farmer card.'], 'urgent' => true, 'at' => null]);
        $sent->refresh()->update(['urgent' => false, 'made_by' => $boss->name, 'made_by_id' => $boss->id]);
        $thandi = Farmer::where('name', 'Thandi')->sole();
        $messages->heard('demo-1', (string) $thandi->phone, 'Can you fetch my eggs too?');

        Area::query()->update(['created_at' => now()->subMonths(4)]);
        foreach (Area::where('parent_id', $region->id)->whereKeyNot($ward->id)->where('level', 'ward')->limit(1)->get() as $other) {
            $who = User::firstOrCreate(['email' => 'other-ward-manager@example.com'], ['name' => 'Mandla', 'phone' => '+27820000050', 'password' => self::PASSWORD]);
            Assignment::firstOrCreate(['user_id' => $who->id, 'role' => 'ward-manager', 'area_id' => $other->id]);
            app(Alerts\Reports::class)->send($who, $other, 'Twelve farmers planted cabbage.', 'The pump at the school is broken. We need a repair before Monday.');
        }
        foreach (Area::where('level', '!=', 'ward')->get() as $area) {
            foreach (['month', 'quarter'] as $every) {
                app(Alerts\Reports::class)->keep($area, $every, ...Alerts\Reports::period($every));
            }
        }
        app()->call([new Alerts\FindAlerts, 'handle']);
        config(['queue.default' => $queue]);
    }

    private function crops(Area $ward, User $officer): void
    {
        if (app(Crops\StartContent::class)->add() === 0) {
            return;
        }
        Crops\Crop::where('key', '!=', 'avocado')->update(['published_at' => now(), 'checked_by' => 'Demo']);
        DB::table('sprays')->insert(['id' => (string) Str::uuid7(), 'name' => 'Example spray', 'wait_days' => 7, 'created_at' => now(), 'updated_at' => now()]);
        $farm = app(Crops\Farm::class);
        $grow = fn (string $name, string $crop, int $days, int $plants, string $plot) => $farm->plant($officer, $farmer = Farmer::where('name', $name)->sole(), Crops\Crop::where('key', $crop)->sole(), [
            'planted_on' => today()->subDays($days)->toDateString(), 'plants' => $plants, 'plot_id' => $farm->addPlot($officer, $farmer, ['name' => $plot, 'm2' => $plants * 2])->id,
        ])->load(['crop', 'farmer']);
        $spinach = $grow('Thandi', 'spinach', 80, 200, 'Behind the house');
        $farm->care($officer, $spinach, 'water', today()->subDays(2));
        $farm->harvest($officer, $spinach, 24, today()->subDays(4));
        $grow('Thandi', 'tomato', 45, 60, 'By the river');
        $cabbage = $grow('Nomsa Dlamini', 'cabbage', 92, 150, 'School garden');
        $farm->care($officer, $cabbage, 'spray', today()->subDay(), ['spray' => 'Example spray', 'wait' => 7]);
        $farm->problem($officer, $grow('Zanele Khumalo', 'maize', 50, 900, 'Top field'), 'worms', 'Small holes in the leaves');
        $leaf = $this->leaf();
        foreach (['Nomsa Dlamini' => 'tomato', 'Gogo Maseko' => 'potato', 'Bheki Mthembu' => 'onion', 'Jabu Ndlovu' => 'spinach'] as $name => $crop) {
            $path = 'problems/'.Str::uuid7().'.jpg';
            Storage::put($path, $leaf);
            $farm->problem($officer, $grow($name, $crop, 40, 80, 'Near the gate'), 'spots', 'Brown rings on the old leaves', photo: $path);
        }
        $grow('Jabu Ndlovu', 'peach', 3000, 12, 'Orchard');
        app(Crops\CountHarvest::class)->count($ward);
    }

    /** A drawing of a leaf with spots. We have no photo of a real sick plant that we may use. */
    private function leaf(): string
    {
        $picture = imagecreatetruecolor(960, 720);
        $colour = fn (int $red, int $green, int $blue): int => (int) imagecolorallocate($picture, $red, $green, $blue);
        imagefill($picture, 0, 0, $colour(206, 222, 190));
        imagesetthickness($picture, 9);
        $points = [];
        for ($n = 0; $n <= 60; $n++) {
            $points[] = [90 + $n * 13, 360 - (int) (sin($n / 60 * M_PI) * 255 + sin($n * 1.3) * 12)];
        }
        for ($n = 60; $n >= 0; $n--) {
            $points[] = [90 + $n * 13, 360 + (int) (sin($n / 60 * M_PI) * 255 + sin($n * 1.3) * 12)];
        }
        imagefilledpolygon($picture, array_merge(...$points), $colour(74, 130, 62));
        $vein = $colour(140, 180, 112);
        imageline($picture, 20, 360, 870, 360, $vein);
        foreach ([190, 320, 450, 580, 700] as $n => $x) {
            $high = [130, 185, 195, 165, 105][$n];
            imageline($picture, $x, 360, $x + 80, 360 - $high, $vein);
            imageline($picture, $x, 360, $x + 80, 360 + $high, $vein);
        }
        foreach ([[300, 270, 92], [470, 455, 120], [610, 265, 76], [380, 420, 52], [700, 420, 64], [520, 250, 44]] as [$x, $y, $size]) {
            foreach ([[1.5, 214, 192, 84], [1, 104, 68, 40], [.74, 150, 106, 66], [.5, 92, 58, 34], [.24, 60, 38, 26]] as [$part, $red, $green, $blue]) {
                imagefilledellipse($picture, $x, $y, (int) ($size * $part), (int) ($size * $part * .9), $colour($red, $green, $blue));
            }
        }
        $whole = imagecreatetruecolor(1060, 980);
        imagefill($whole, 0, 0, $colour(206, 222, 190));
        imagecopy($whole, $picture, 50, 130, 0, 0, 960, 720);
        ob_start();
        imagejpeg($whole, null, 85);

        return (string) ob_get_clean();
    }

    private function animals(Area $ward, User $officer): void
    {
        if (app(Livestock\StartContent::class)->add() === 0) {
            return;
        }
        Livestock\Kind::where('key', '!=', 'catfish')->update(['published_at' => now(), 'checked_by' => 'Demo']);
        Livestock\Kind::where('key', 'broilers')->update(['plan' => [['day' => 21, 'name' => 'Example vaccine']]]);
        DB::table('medicines')->insert(['id' => (string) Str::uuid7(), 'name' => 'Example powder', 'wait_eggs' => 7, 'wait_meat' => 14, 'created_at' => now(), 'updated_at' => now()]);
        $animals = app(Livestock\Animals::class);
        $keep = fn (string $name, string $kind, int $number, int $weeks, ?string $place = null) => $animals->add($officer, Farmer::where('name', $name)->sole(), Livestock\Kind::where('key', $kind)->sole(), ['number' => $number, 'weeks' => $weeks, 'name' => $place, 'day' => today()->subDays(20)]);
        $lay = function (Livestock\Group $hens, array $eggs) use ($animals, $officer): void {
            foreach ($eggs as $n => $count) {
                $animals->day($officer, $hens, 'eggs', today()->subDays(count($eggs) - $n), ['count' => $count]);
            }
        };
        $hens = $keep('Thandi', 'layers', 50, 24);
        $lay($hens, [36, 38, 37, 40, 41, 40, 42, 43, 41, 44, 43, 44]);
        $animals->day($officer, $hens, 'feed', today()->subDay(), ['kg' => 6]);
        $keep('Thandi', 'tilapia', 300, 20);
        $nomsa = $keep('Nomsa Dlamini', 'layers', 80, 30, 'Big house');
        $lay($nomsa, [62, 64, 61, 63, 65, 62, 60, 41, 38, 36]);
        $animals->medicine($officer, $nomsa, 'medicine', today()->subDay(), ['medicine' => 'Example powder', 'waitEggs' => 7, 'waitMeat' => 14]);
        $keep('Zanele Khumalo', 'broilers', 100, 0);
        foreach (['Gogo Maseko' => 'village-hens', 'Jabu Ndlovu' => 'ducks', 'Bheki Mthembu' => 'broilers'] as $name => $kind) {
            $animals->day($officer, $keep($name, $kind, 40, 3), 'dead', today(), ['count' => 6]);
        }
        app(Livestock\CountAnimals::class)->count($ward);
    }

    private function weighing(Area $ward, User $clerk, User $checker): void
    {
        if (Weighing\Point::exists()) {
            return;
        }
        $school = Weighing\Point::create(['area_id' => $ward->id, 'area_path' => $ward->path, 'name' => 'Behind the school']);
        Weighing\Point::create(['area_id' => $ward->id, 'area_path' => $ward->path, 'name' => 'Clinic road']);
        $scale = app(Weighing\Scale::class);
        $crop = fn (string $key): string => 'crop:'.Crops\Crop::where('key', $key)->value('id');
        $eggs = 'eggs:'.Livestock\Kind::where('key', 'layers')->value('id');
        $weigh = fn (string $name, string $product, array $crates, int $ago, float $tare = 1.5) => $scale->weigh($clerk, Farmer::where('name', $name)->sole(), ['product' => $product, 'crates' => $crates, 'tare' => $tare, 'point' => $school->id], now()->subDays($ago));
        foreach ([[6, 14], [5, 22.5], [4, 9], [3, 31], [2, 18.5]] as [$ago, $kg]) {
            $scale->grade($checker, $weigh('Gogo Maseko', $crop('spinach'), [$kg], $ago), $ago % 2 === 0 ? 'A' : 'B', null);
            Weighing\CountWeights::count($ward, today()->subDays($ago)->toDateString());
        }
        $scale->grade($checker, $weigh('Thandi', $crop('spinach'), [13.5, 12], 3), 'A', null);
        $scale->grade($checker, $weigh('Thandi', $crop('tomato'), [9.5], 1), 'refused', 'rotten');
        $weigh('Thandi', $eggs, [30, 14], 0, 0);
        $weigh('Gogo Maseko', $crop('spinach'), [16.5, 11.25], 0);
        $weigh('Jabu Ndlovu', $crop('peach'), [21], 0);
        $weigh('Nomsa Dlamini', $crop('cabbage'), [18], 0);
        $scale->ask($clerk, $weigh('Jabu Ndlovu', $crop('carrot'), [12.5], 0), ['kind' => 'weight', 'now' => 10.5, 'why' => 'I read the scale wrong']);
        foreach ([3, 1, 0] as $ago) {
            Weighing\CountWeights::count($ward, today()->subDays($ago)->toDateString());
        }
    }

    private function training(Area $ward, User $trainer): void
    {
        if (app(StartContent::class)->add() === 0) {
            return;
        }
        // Open for the demo. In a real programme a person who knows farming opens each one.
        Lesson::where('key', '!=', 'fruit-trees')->update(['published_at' => now(), 'checked_by' => 'Demo']);
        Advice::query()->update(['published_at' => now(), 'checked_by' => 'Demo']);
        // One that is there in every month, so that the demo is never empty.
        Advice::where('key', 'heat-hens')->update(['months' => []]);
        $training = app(Training::class);
        $hens = Lesson::where('key', 'healthy-hens')->sole();
        $done = $training->plan($trainer, $hens, $ward, ['place' => 'School hall', 'on_day' => today()->subWeek()->toDateString(), 'at_time' => '09:00']);
        foreach (['Thandi', 'Nomsa Dlamini', 'Gogo Maseko'] as $name) {
            $training->came($trainer, $done, Farmer::where('name', $name)->sole(), true);
        }
        $training->finish($trainer, $done, true);
        $training->learn($trainer, Farmer::where('name', 'Nomsa Dlamini')->sole(), $hens, [0, 1, 0]);
        $training->plan($trainer, Lesson::where('key', 'clean-harvest')->sole(), $ward, ['place' => 'Under the big tree', 'on_day' => today()->toDateString(), 'at_time' => '14:00']);
        app(Needs::class)->count($ward);
    }

    private function farmers(Area $ward, User $officer): void
    {
        $farmers = app(Farmers::class);
        $all = [
            ['Thandi', '+27820000001', ['vegetables', 'eggs'], 0, ['photo' => false, 'place' => true, 'messages' => true, 'share' => false]],
            ['Nomsa Dlamini', null, ['vegetables', 'chickens', 'eggs'], 2, ['photo' => false, 'place' => false, 'messages' => true, 'share' => true]],
            ['Bheki Mthembu', '+27820000102', ['fish'], 1, ['photo' => false, 'place' => true, 'messages' => true, 'share' => true]],
            ['Zanele Khumalo', '+27820000103', ['grain', 'vegetables'], 4, []],
            ['Jabu Ndlovu', null, ['fruit', 'seedlings'], 3, ['photo' => false]],
            ['Gogo Maseko', '+27820000105', ['eggs', 'chickens'], 6, ['photo' => false, 'place' => false, 'messages' => false, 'share' => false]],
        ];
        foreach ($all as [$name, $phone, $farms, $face, $answers]) {
            if (! Farmer::where('name', $name)->exists()) {
                $farmers->add($officer, $ward, ['name' => $name, 'phone' => $phone, 'farms' => $farms, 'face' => $face, 'adults' => 2, 'children' => $face], $answers);
            }
        }
    }
}
