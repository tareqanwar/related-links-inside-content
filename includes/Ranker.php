<?php

namespace RLIC;

/** Pure BM25 scorer; corpus statistics come from the local inverted index. */
final class Ranker
{

    public function score(array $query, array $terms, array $documentFrequency, int $documents, float $averageLength, int $length): float
    {
        if ($documents < 1 || $averageLength <= 0 || $length < 1) {
            return 0.0;
        }
        $score = 0.0;
        $matchedTerms = 0;
        foreach ($query as $term => $weight) {
            $frequency = $terms[$term] ?? 0;
            if ($frequency <= 0 || !isset($documentFrequency[$term])) {
                continue;
            }
            $matchedTerms++;
            $df = min($documents, max(0, $documentFrequency[$term]));
            $idf = log(1 + ($documents - $df + 0.5) / ($df + 0.5));
            $normalization = 1.2 * (0.25 + 0.75 * $length / $averageLength);
            $score += $idf * ($frequency * 2.2) / ($frequency + $normalization) * (1 + log(1 + $weight));
        }
        // One incidental word is too weak when the source has a richer query.
        return $matchedTerms >= min(2, count($query)) ? $score : 0.0;
    }

    public function order(array $scores, array $manual, string $mode, int $limit): array
    {
        $manual = array_values(array_unique(array_filter(array_map('intval', $manual), static function ($id) {
            return $id > 0;
        })));
        uksort($scores, static function ($a, $b) use ($scores) {
            return $scores[$b] <=> $scores[$a] ?: (int) $a <=> (int) $b;
        });
        $automatic = array_map('intval', array_keys(array_filter($scores, static function ($score) {
            return $score > 0;
        })));
        $ids = 'manual' === $mode ? $manual : ('automatic' === $mode ? $automatic : array_merge($manual, $automatic));
        return array_slice(array_values(array_unique($ids)), 0, max(1, min(12, $limit)));
    }
}
