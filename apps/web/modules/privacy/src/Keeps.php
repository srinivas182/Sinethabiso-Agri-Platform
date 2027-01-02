<?php

namespace Modules\Privacy;

use App\Platform\Privacy\PersonData;

/** What we keep and for how long, in one list. The years are our proposal: a lawyer and an accountant must confirm them. */
class Keeps
{
    /** What does not hang on one farmer: [what, how long, why, by itself] */
    private const OTHERS = [
        ['What people changed in the platform', 'Always', 'So that nobody can hide a change. It is sealed, and it holds names of staff and card numbers', false],
        ['Questions to the helper', '1 year', 'To make the answers better', true],
        ['Lists of farmers that somebody uploaded', '30 days', 'To look again when something went wrong', true],
        ['Calls of partner systems', '30 days', 'To find problems', true],
        ['Alerts that are over', '90 days', 'To look back', true],
        ['Who wanted to buy and never did', '90 days', 'They can try again', true],
        ['Requests about privacy', '7 years', 'To prove that we answered. Without a name after erasing', false],
        ['Backups', 'Not decided', 'There is no server yet', false],
    ];

    public function __construct(private readonly PersonData $data) {}

    /** @return list<array{what: string, long: string, why: string, auto: bool, part: bool}> */
    public function all(): array
    {
        $all = [];
        foreach ($this->data->parts() as $part) {
            $all[] = ['what' => $part['name'], 'long' => 'As long as the farmer is with us', 'why' => 'To do the work', 'auto' => false, 'part' => true, 'picture' => $part['picture'],
                'after' => $part['stays'] === null ? 'Everything goes' : "Stays without a name: {$part['stays']}".($part['years'] === null ? '' : ", {$part['years']} years"), 'because' => $part['why']];
        }
        foreach (self::OTHERS as [$what, $long, $why, $auto]) {
            $all[] = ['what' => $what, 'long' => $long, 'why' => $why, 'auto' => $auto, 'part' => false, 'picture' => null, 'after' => null, 'because' => null];
        }

        return $all;
    }
}
