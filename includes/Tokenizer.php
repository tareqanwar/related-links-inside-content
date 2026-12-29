<?php

namespace RLIC;

/** Bounded Unicode text features with configurable stopwords and light English normalization. */
final class Tokenizer
{
    public const MODEL = 'bm25f-1';
    private $custom;

    public function __construct(array $stopwords = [])
    {
        $this->custom = array_map(['RLIC\\Language', 'fold'], array_values(array_filter($stopwords, 'is_string')));
    }

    public function signature(): string
    {
        $words = $this->custom;
        sort($words, SORT_STRING);
        return hash('sha256', self::MODEL . json_encode($words));
    }

    public function frequencies(string $text, string $language = 'en'): array
    {
        // Cap input before regex work; the token limit also bounds allocation and scanning.
        $text = Language::bounded($text, 262144);
        $text = Language::lower($text);
        $stopwords = array_fill_keys(array_merge(Language::stopwords($language), $this->custom), true);
        $result = [];
        $offset = 0;
        for ($seen = 0; $seen < 12000 && preg_match('/[\p{L}\p{N}][\p{L}\p{N}\p{M}]{1,63}/u', $text, $match, PREG_OFFSET_CAPTURE, $offset); $seen++) {
            $term = Language::fold($match[0][0]);
            $offset = $match[0][1] + strlen($match[0][0]);
            if (isset($stopwords[$term]) || ctype_digit($term)) { continue; }
            if ('en' === Language::normalize($language) && strlen($term) > 4 && !in_array($term, ['series','species'], true)) {
                if (substr($term, -3) === 'ies') { $term = substr($term, 0, -3) . 'y'; }
                elseif (substr($term, -4) === 'sses') { $term = substr($term, 0, -2); }
                elseif (substr($term, -1) === 's' && !in_array(substr($term, -2), ['ss','us','is'], true)) { $term = substr($term, 0, -1); }
            }
            preg_match('/^.{1,64}/us', $term, $bounded);
            $term = $bounded[0];
            $result[$term] = ($result[$term] ?? 0) + 1;
        }
        return $result;
    }

    public function fields(string $title, string $excerpt, string $body, string $language = 'en'): array
    {
        $fields = ['title' => $this->frequencies($title, $language), 'excerpt' => $this->frequencies($excerpt, $language), 'body' => $this->frequencies($body, $language)];
        $terms = [];
        foreach (['title' => 4, 'excerpt' => 2, 'body' => 1] as $field => $weight) {
            foreach ($fields[$field] as $term => $frequency) { $terms[$term] = ($terms[$term] ?? 0) + $frequency * $weight; }
        }
        arsort($terms, SORT_NUMERIC);
        $terms = array_slice($terms, 0, 2000, true);
        $vector = $fields['body']; arsort($vector, SORT_NUMERIC);
        return ['terms' => $terms, 'fields' => $fields, 'lengths' => array_map('array_sum', $fields),
            'signature' => ['title' => array_slice(array_keys($fields['title']), 0, 24), 'body' => array_slice($vector, 0, 64, true), 'body_hash' => trim($body) === '' ? '' : hash('sha256', trim($body))]];
    }

    public function document(string $title, string $excerpt, string $body): array
    {
        return $this->fields($title, $excerpt, $body)['terms'];
    }
}
