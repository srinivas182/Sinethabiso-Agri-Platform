<?php

namespace Modules\AiHelper;

/**
 * An outside service that understands a question better than our own list of words.
 *
 * It gets the words of the question without names and numbers, and our checked sentences, which are public.
 * It gets no name, no phone, no farm and no money. It only chooses: whatever it writes, no farmer ever reads it.
 */
interface Brain
{
    public function key(): string;

    public function name(): string;

    /**
     * @param  list<Passage>  $passages
     *
     * @throws NoThought
     */
    public function choose(string $question, array $passages): Choice;

    /**
     * Which of our fixed numbers does somebody in the office ask for? The topic is its key, or null.
     *
     * @param  array<string, string>  $numbers  Key => name and words
     *
     * @throws NoThought
     */
    public function pick(string $question, array $numbers): Choice;
}
