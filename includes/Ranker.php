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

    public static function fields(): array
    {
        return ['title' => ['weight' => 4.0, 'b' => 0.3], 'excerpt' => ['weight' => 2.0, 'b' => 0.5], 'body' => ['weight' => 1.0, 'b' => 0.75]];
    }

    public function scoreFields(array $query, array $fields, array $df, int $documents, array $average, array $lengths, array $titleQuery = []): float
    {
        if ($documents < 1 || !$query) { return 0.0; }
        $score = 0.0; $matched = 0; $rareTitle = false; $titleMatches = 0; $informative = false;
        foreach ($query as $term => $weight) {
            $frequency = 0.0;
            foreach (self::fields() as $field => $parameters) {
                $normalizer = 1 - $parameters['b'] + $parameters['b'] * ($lengths[$field] ?? 0) / max(1, $average[$field] ?? 1);
                $frequency += $parameters['weight'] * ($fields[$field][$term] ?? 0) / $normalizer;
            }
            if ($frequency <= 0 || !isset($df[$term])) { continue; }
            $matched++;
            $informative = $informative || $df[$term] < $documents * 0.9 || $documents <= 10;
            if (isset($titleQuery[$term]) && !empty($fields['title'][$term])) {
                $titleMatches++;
                $rareTitle = $rareTitle || $df[$term] <= max(2, $documents * 0.02);
            }
            $idf = log(1 + ($documents - min($documents, $df[$term]) + 0.5) / (min($documents, $df[$term]) + 0.5));
            $score += $idf * $frequency * 2.2 / ($frequency + 1.2) * (1 + log(1 + $weight));
        }
        if (!$informative || ($matched < min(2, count($query)) && !$rareTitle)) { return 0.0; }
        return $score * (1 + 0.4 * $titleMatches / max(1, count($titleQuery)));
    }

    /** Suppress near-identical destinations while preserving relevance order. */
    public function diversify(array $ids, array $signatures, int $limit = 60): array
    {
        $selected = [];
        foreach ($ids as $id) {
            $signature = $signatures[$id] ?? [];
            $duplicate = false;
            foreach ($selected as $previous) {
                $other = $signatures[$previous] ?? [];
                if (!empty($signature['body_hash']) && $signature['body_hash'] === ($other['body_hash'] ?? '')) { $duplicate = true; break; }
                $title = $signature['title'] ?? []; $otherTitle = $other['title'] ?? [];
                $union = count(array_unique(array_merge($title, $otherTitle)));
                if (min(count($title), count($otherTitle)) >= 3 && count(array_intersect($title, $otherTitle)) / max(1, $union) >= 0.85) { $duplicate = true; break; }
                $a = $signature['body'] ?? []; $b = $other['body'] ?? [];
                if (min(count($a), count($b)) < 12) { continue; }
                $dot = $aa = $bb = 0;
                foreach ($a as $term => $value) { $dot += $value * ($b[$term] ?? 0); $aa += $value * $value; }
                foreach ($b as $value) { $bb += $value * $value; }
                if ($aa && $bb && $dot / sqrt($aa * $bb) >= 0.96) { $duplicate = true; break; }
            }
            if (!$duplicate) { $selected[] = $id; }
            if (count($selected) >= max(1, min(60, $limit))) { break; }
        }
        return $selected;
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
        return array_slice(array_values(array_unique($ids)), 0, max(1, min(60, $limit)));
    }
}
