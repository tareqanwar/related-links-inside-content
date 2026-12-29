<?php

namespace RLIC;

final class Recommendations
{
    private $index;
    private $ranker;

    public function __construct(Index $index, Ranker $ranker)
    {
        $this->index = $index;
        $this->ranker = $ranker;
    }

    public function manual(int $id): array
    {
        $pins = get_post_meta($id, '_rlic_manual', true);
        if (is_array($pins)) {
            return array_values(array_filter(array_map('absint', $pins)));
        }
        $pins = [];
        foreach (['one', 'two', 'three'] as $slot) {
            $pins[] = absint(get_post_meta($id, 'rlic_tareqanwar_post_link_' . $slot, true));
        }
        return array_values(array_filter($pins));
    }

    public function scores(int $id): array
    {
        $generation = get_option('rlic_generation', '0');
        $key = 'rlic_scores_' . $id;
        $cached = get_transient($key);
        if (is_array($cached) && ($cached['generation'] ?? null) === $generation) {
            return $cached['scores'];
        }
        $matches = $this->index->matches($id);
        $stats = $this->index->statistics();
        $scores = [];
        foreach ($matches['documents'] as $candidate => $document) {
            $scores[$candidate] = $this->ranker->score($matches['query'], $document['terms'], $matches['df'], (int) $stats['count'], (float) $stats['average'], $document['length']);
        }
        // A small bounded taxonomy boost supplements lexical matches and supports image-only posts.
        $terms = wp_get_object_terms($id, ['category', 'post_tag']);
        $sourceTerms = is_wp_error($terms) ? [] : array_map(static function ($term) {
            return $term->term_taxonomy_id;
        }, array_filter($terms, static function ($term) {
            return 'category' !== $term->taxonomy || (int) $term->term_id !== (int) get_option('default_category');
        }));
        if (!is_wp_error($sourceTerms) && $sourceTerms) {
            $query = new \WP_Query(['post_type' => Index::types(), 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 100,
                'post__not_in' => [$id], 'fields' => 'ids', 'no_found_rows' => true,
                'tax_query' => [['taxonomy' => '', 'field' => 'term_taxonomy_id', 'terms' => $sourceTerms]]]);
            foreach ($query->posts as $candidate) {
                $other = wp_get_object_terms($candidate, ['category', 'post_tag'], ['fields' => 'tt_ids']);
                if (!is_wp_error($other) && $other) {
                    $intersection = count(array_intersect($sourceTerms, $other));
                    $union = count(array_unique(array_merge($sourceTerms, $other)));
                    $scores[$candidate] = ($scores[$candidate] ?? 0) + 1.5 * $intersection / max(1, $union);
                }
            }
        }
        unset($scores[$id]);
        // Stable per-source keys avoid accumulating a new transient for every generation.
        set_transient($key, ['generation' => $generation, 'scores' => $scores], 300);
        return $scores;
    }

    public function get(int $id, string $mode = 'hybrid', int $limit = 3): array
    {
        if ($id < 1 || !Index::eligible(get_post($id))) {
            return [];
        }
        $allowed = static function ($candidate) use ($id) {
            return $candidate !== $id && Index::eligible(get_post($candidate));
        };
        $manual = array_values(array_filter($this->manual($id), $allowed));
        $scores = 'manual' === $mode ? [] : array_filter($this->scores($id), static function ($candidate) use ($allowed) {
            return $allowed((int) $candidate);
        }, ARRAY_FILTER_USE_KEY);
        $ids = $this->ranker->order($scores, $manual, $mode, $limit);
        return array_values(array_filter(array_map('get_post', $ids), ['RLIC\\Index', 'eligible']));
    }

    public function render(int $id, string $mode = 'hybrid', int $count = 3, string $label = ''): string
    {
        $posts = $this->get($id, $mode, $count);
        if (!$posts) {
            return '';
        }
        $settings = Plugin::settings();
        $label = '' === $label ? $settings['label'] : $label;
        $html = '<aside class="rlic-related" aria-label="' . esc_attr($label) . '"><h2 class="rlic-related__heading">' . esc_html($label) . '</h2><ul class="rlic-related__list">';
        foreach ($posts as $post) {
            $html .= '<li><a href="' . esc_url(get_permalink($post)) . '">' . esc_html(get_the_title($post) ?: __('Untitled', 'related-links-inside-content')) . '</a></li>';
        }
        return $html . '</ul></aside>';
    }

    public function legacy(string $slot): string
    {
        $source = (int) get_the_ID();
        $target = absint(get_post_meta($source, 'rlic_tareqanwar_post_link_' . $slot, true));
        if ($target < 1 || $target === $source || !Index::eligible(get_post($target))) {
            return '';
        }
        return '<p class="rlic_tareqanwar_link">' . esc_html(Plugin::settings()['label']) . ': <a href="' . esc_url(get_permalink($target)) . '">' . esc_html(get_the_title($target)) . '</a></p>';
    }
}
