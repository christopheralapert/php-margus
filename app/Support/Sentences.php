<?php

namespace App\Support;

use IntlBreakIterator;

final class Sentences
{
    /** @return list<string> */
    public static function split(string $text, string $locale): array
    {
        $iterator = IntlBreakIterator::createSentenceInstance($locale);
        $iterator->setText($text);

        return array_values(array_filter(array_map(trim(...), iterator_to_array($iterator->getPartsIterator())), 'strlen'));
    }

    public static function isComplete(string $text): bool
    {
        return preg_match('/(?<!\.)[.!?]["”’»)]*\z/u', $text) === 1;
    }
}
