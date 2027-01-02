<?php

namespace App\Platform\People;

use App\Platform\Settings\Settings;

/**
 * The 24 roles and what each one may do, in words that everybody understands.
 * A customer can change what a role may do. Some things stay locked, and some never go together.
 */
class Roles
{
    /** ability => [group, words] */
    public const ABILITIES = [
        'own.see' => ['Farmers', 'See their own farm, slips and money'],
        'farmers.see' => ['Farmers', 'See farmers'],
        'farmers.write' => ['Farmers', 'Add and change farmers'],
        'training.write' => ['Farmers', 'Give training and mark who was there'],
        'messages.write' => ['Farmers', 'Write messages to farmers, and check those of others'],
        'lessons.manage' => ['Farmers', 'Write lessons and advice'],
        'crops.manage' => ['Farmers', 'Set growing times and sprays'],
        'animals.manage' => ['Farmers', 'Set animals, vaccine plans and medicines'],
        'weights.write' => ['Harvest', 'Weigh a harvest'],
        'weights.grade' => ['Harvest', 'Give a grade'],
        'weights.correct' => ['Harvest', 'Correct a weight, with a reason'],
        'nursery.write' => ['Nursery', 'Do the jobs in the nursery'],
        'nursery.plan' => ['Nursery', 'Plan what is sown'],
        'nursery.release' => ['Nursery', 'Let seedlings leave, or stop them'],
        'deliveries.write' => ['Market', 'Drive and hand over loads'],
        'market.write' => ['Market', 'Set prices and lots'],
        'market.buy' => ['Market', 'Buy at the market'],
        'payments.prepare' => ['Money', 'Prepare payments'],
        'payments.approve' => ['Money', 'Approve payments'],
        'payments.see' => ['Money', 'See payments'],
        'costs.write' => ['Money', 'Write down costs'],
        'costs.agree' => ['Money', 'Agree to costs of the area'],
        'accounts.manage' => ['Money', 'Keep the accounts and the budgets'],
        'reports.see' => ['Reports', 'See numbers of the area'],
        'jobs.give' => ['Reports', 'Give jobs and ask questions'],
        'goals.manage' => ['Reports', 'Set goals and plans'],
        'results.see' => ['Reports', 'See results without names'],
        'people.see' => ['People', 'See who works here'],
        'people.manage' => ['People', 'Add people and give roles'],
        'areas.manage' => ['Set up', 'Add and close areas'],
        'roles.manage' => ['Set up', 'Change what a role may do'],
        'languages.manage' => ['Set up', 'Check texts and record voices'],
        'messages.manage' => ['Set up', 'Set the limit and the price of messages'],
        'brand.manage' => ['Set up', 'Change name, logo and colours'],
        'requests.manage' => ['Set up', 'Answer demo requests'],
        'history.see' => ['Control', 'See the change history'],
        'audit.write' => ['Control', 'Ask for proof and write findings'],
        'audit.see' => ['Control', 'Read what the auditor found'],
        'privacy.manage' => ['Control', 'Answer privacy requests'],
        'support.help' => ['Control', 'Help people by phone'],
        'modules.manage' => ['Platform', 'Switch modules on and off'],
        'integrations.manage' => ['Platform', 'Connect outside services'],
        'health.see' => ['Platform', 'See if all parts work'],
    ];

    /** Whoever may do one of these needs a second step: a phone number can be stolen with a SIM swap. */
    public const SENSITIVE = [
        'payments.prepare', 'payments.approve', 'payments.see', 'accounts.manage', 'history.see', 'audit.write', 'privacy.manage', 'areas.manage',
        'roles.manage', 'modules.manage', 'integrations.manage', 'people.manage',
    ];

    /** A role with one of these is only given by a person who manages people in the whole nation. */
    public const NATIONAL = [
        'payments.prepare', 'payments.approve', 'payments.see', 'accounts.manage', 'history.see', 'audit.write', 'privacy.manage', 'areas.manage',
        'roles.manage', 'modules.manage', 'integrations.manage',
    ];

    /** These stay with the roles that have them. They cannot be switched on the page. */
    public const LOCKED = ['modules.manage', 'integrations.manage', 'health.see', 'roles.manage', 'areas.manage'];

    /** One person never does both. */
    public const NEVER_TOGETHER = [
        ['payments.prepare', 'payments.approve'],
        ['accounts.manage', 'payments.approve'],
        ['weights.write', 'payments.approve'],
        ['weights.correct', 'payments.approve'],
        ['nursery.write', 'nursery.release'],
        // Who looks at the work of others never does this work.
        ['audit.write', 'payments.approve'],
        ['audit.write', 'payments.prepare'],
        ['audit.write', 'accounts.manage'],
        ['audit.write', 'farmers.write'],
        ['audit.write', 'weights.write'],
        ['audit.write', 'weights.correct'],
        ['audit.write', 'costs.write'],
        ['audit.write', 'costs.agree'],
        ['audit.write', 'roles.manage'],
        // Who sells never buys, and who buys never decides about money.
        ['market.write', 'market.buy'],
        ['market.buy', 'payments.approve'],
        ['audit.write', 'market.write'],
        // Who is measured never sets the goal.
        ['farmers.write', 'goals.manage'],
        ['weights.correct', 'goals.manage'],
    ];

    /** What goes along to the person who stands in while somebody is away: to look, and to say yes or no. Nothing else. */
    public const PASS_ON = ['costs.agree', 'payments.approve', 'payments.see', 'weights.correct', 'messages.write', 'jobs.give'];

    /** The auditor looks at everything and changes nothing, so this role stands alone. */
    public const ALONE = ['internal-auditor'];

    /** key => [name, product, smallest level, one sentence, abilities] */
    private const LIST = [
        'farmer' => ['Farmer', 'field', 'ward', 'Grows, sells and gets paid.', ['own.see']],
        'field-officer' => ['Field officer', 'field', 'ward', 'Visits farmers and records the facts.', ['farmers.see', 'farmers.write', 'training.write', 'weights.write', 'costs.write']],
        'trainer' => ['Trainer', 'field', 'ward', 'Teaches, and knows who was there.', ['farmers.see', 'training.write']],
        'ward-manager' => ['Ward manager', 'field', 'ward', 'Keeps the ward moving and correct.', ['people.see', 'people.manage', 'farmers.see', 'farmers.write', 'weights.correct', 'reports.see', 'jobs.give', 'messages.write', 'costs.write', 'costs.agree']],
        'weighing-clerk' => ['Weighing clerk', 'field', 'ward', 'Weighs fast and fairly.', ['farmers.see', 'weights.write']],
        'quality-checker' => ['Quality checker', 'field', 'ward', 'Grades the same way every time.', ['weights.grade']],
        'nursery-manager' => ['Nursery manager', 'nursery', 'region', 'Has the right seedlings at the right time.', ['nursery.plan', 'nursery.write', 'reports.see', 'costs.write']],
        'nursery-worker' => ['Nursery worker', 'nursery', 'region', "Does today's jobs in the nursery.", ['nursery.write']],
        'seedling-quality-officer' => ['Seedling quality officer', 'nursery', 'region', 'Lets only strong seedlings leave.', ['nursery.release']],
        'driver' => ['Driver', 'market', 'region', 'Brings the right load on time.', ['deliveries.write', 'costs.write']],
        'market-manager' => ['Market manager', 'market', 'nation', 'Brings supply and buyers together.', ['market.write', 'reports.see']],
        'buyer' => ['Buyer', 'market', 'nation', 'Buys good food and knows where it grew.', ['market.buy']],
        'regional-manager' => ['Regional manager', 'control', 'region', 'Helps the weakest wards first.', ['people.see', 'people.manage', 'farmers.see', 'reports.see', 'jobs.give', 'messages.write', 'costs.write', 'costs.agree']],
        'provincial-manager' => ['Provincial manager', 'control', 'province', 'Compares regions and removes blocks.', ['people.see', 'people.manage', 'farmers.see', 'reports.see', 'jobs.give', 'messages.write', 'costs.write', 'costs.agree']],
        'national-executive' => ['National executive', 'control', 'nation', 'Keeps the season on time and in budget.', ['people.see', 'reports.see', 'jobs.give', 'goals.manage', 'messages.write', 'audit.see']],
        'group-ceo' => ['Group CEO', 'control', 'nation', 'Sees the nation and acts early.', ['people.see', 'reports.see', 'payments.see', 'jobs.give', 'audit.see']],
        'finance-manager' => ['Finance manager', 'finance', 'nation', 'Makes every rand match.', ['payments.prepare', 'payments.see', 'reports.see', 'costs.write', 'accounts.manage']],
        'payment-approver' => ['Payment approver', 'finance', 'nation', 'Stops wrong payments and lets right ones go.', ['payments.approve', 'payments.see']],
        'internal-auditor' => ['Internal auditor', 'shared', 'nation', 'Finds out what happened. Changes nothing.', ['history.see', 'audit.write', 'audit.see', 'payments.see', 'people.see', 'farmers.see', 'reports.see']],
        'privacy-officer' => ['Privacy officer', 'shared', 'nation', 'Protects people and answers them.', ['privacy.manage', 'history.see', 'people.see']],
        'programme-administrator' => ['Programme administrator', 'shared', 'nation', 'Sets up areas, people and rules.', ['people.see', 'people.manage', 'areas.manage', 'roles.manage', 'goals.manage', 'languages.manage', 'lessons.manage', 'crops.manage', 'animals.manage', 'brand.manage', 'requests.manage', 'messages.write', 'messages.manage']],
        'support-agent' => ['Support agent', 'shared', 'nation', 'Helps people by phone, step by step.', ['people.see', 'support.help']],
        'funder' => ['Funder or government', 'market', 'nation', 'Trusts the results. Never sees a name.', ['results.see']],
        'platform-hq' => ['Platform HQ', 'shared', 'nation', 'Keeps the platform safe and up to date.', ['modules.manage', 'integrations.manage', 'health.see', 'brand.manage', 'languages.manage', 'requests.manage', 'history.see', 'people.see', 'people.manage', 'areas.manage', 'roles.manage']],
    ];

    public function __construct(private readonly Settings $settings) {}

    /** @return array<string, Role> */
    public function all(): array
    {
        $changed = $this->settings->get('roles', []);
        $roles = [];
        foreach (self::LIST as $key => [$name, $product, $level, $sentence, $abilities]) {
            $roles[$key] = new Role($key, $name, $product, $level, $sentence, $changed[$key] ?? $abilities, $abilities);
        }

        return $roles;
    }

    public function find(string $key): ?Role
    {
        return $this->all()[$key] ?? null;
    }

    /** @param list<string>|null $abilities Null brings back the standard */
    public function change(string $key, ?array $abilities): void
    {
        $changed = $this->settings->get('roles', []);
        unset($changed[$key]);
        $this->settings->put('roles', $abilities === null ? $changed : [...$changed, $key => $abilities]);
    }

    /**
     * Why these abilities cannot be held by one person. Null when they can.
     *
     * @param  list<string>  $abilities
     */
    public static function clash(array $abilities): ?string
    {
        foreach (self::NEVER_TOGETHER as [$one, $other]) {
            if (in_array($one, $abilities, true) && in_array($other, $abilities, true)) {
                return '"'.self::ABILITIES[$one][1].'" and "'.self::ABILITIES[$other][1].'" must be two people.';
            }
        }

        return null;
    }
}
