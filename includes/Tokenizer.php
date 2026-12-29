<?php

namespace RLIC;

/** Language-neutral Unicode segmentation; stopwords are deliberately configurable. */
final class Tokenizer
{
    private $stopwords;

    public function __construct(array $stopwords = [])
    {
        $this->stopwords = array_fill_keys(array_merge(explode(' ', 'the and for that this with from your have will are was were has not but into its can you our their they them then than also more about when what which who how where why been being would could should these those'), $stopwords), true);
    }

    public function frequencies(string $text): array
    {
        $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\p{M}]{1,63}/u', $text, $matches);
        $result = [];
        foreach (array_slice($matches[0], 0, 12000) as $term) {
            if (!isset($this->stopwords[$term]) && !ctype_digit($term)) {
                $result[$term] = ($result[$term] ?? 0) + 1;
            }
        }
        return $result;
    }

    public function document(string $title, string $excerpt, string $body): array
    {
        $terms = [];
        foreach ([[$title, 4], [$excerpt, 2], [$body, 1]] as $field) {
            foreach ($this->frequencies($field[0]) as $term => $count) {
                $terms[$term] = ($terms[$term] ?? 0) + $count * $field[1];
            }
        }
        arsort($terms, SORT_NUMERIC);
        return array_slice($terms, 0, 2000, true);
    }
}
