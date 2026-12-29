<?php

namespace RLIC;

/** Offline labelled relevance metrics; no visitor tracking or external requests. */
final class Evaluator
{
    public function evaluate(array $ranked, array $grades, int $k = 3): array
    {
        $k = max(1, min(12, $k));
        $gain = static function ($grade, $position) { return (2 ** max(0, min(3, (int) $grade)) - 1) / log($position + 2, 2); };
        $dcg = 0.0; $relevant = 0; $seen = [];
        foreach (array_slice($ranked, 0, $k) as $position => $id) {
            $grade = isset($seen[$id]) ? 0 : (int) ($grades[$id] ?? 0);
            $seen[$id] = true;
            $dcg += $gain($grade, $position);
            $relevant += $grade > 0 ? 1 : 0;
        }
        $ideal = array_values($grades); rsort($ideal, SORT_NUMERIC); $idcg = 0.0;
        foreach (array_slice($ideal, 0, $k) as $position => $grade) { $idcg += $gain($grade, $position); }
        $possible = count(array_filter($grades, static function ($grade) { return $grade > 0; }));
        return ['ndcg' => $idcg > 0 ? $dcg / $idcg : 0.0, 'precision' => $relevant / $k, 'recall' => $possible ? $relevant / $possible : 0.0];
    }
}
