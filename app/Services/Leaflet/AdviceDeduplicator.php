<?php

namespace App\Services\Leaflet;

final class AdviceDeduplicator
{
    /**
     * @template T
     *
     * @param  iterable<T>  $items
     * @param  callable(T): string  $text
     * @return list<T>
     */
    public static function keepFirst(iterable $items, callable $text): array
    {
        $kept = [];
        $seen = [];
        foreach ($items as $item) {
            $normalized = trim(preg_replace('/[\s\p{P}]+/u', ' ', mb_strtolower($text($item))));
            $tokens = array_unique(explode(' ', $normalized));
            foreach ($seen as [$previous, $previousTokens]) {
                $intersection = count(array_intersect($tokens, $previousTokens));
                $union = count($tokens) + count($previousTokens) - $intersection;
                if ($intersection / $union >= 0.7) {
                    continue 2;
                }
                similar_text($previous, $normalized, $similarity);
                if ($similarity >= 85) {
                    continue 2;
                }
            }
            $kept[] = $item;
            $seen[] = [$normalized, $tokens];
        }

        return $kept;
    }
}
