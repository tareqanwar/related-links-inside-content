<?php

namespace RLIC;

final class Recommendations
{
    private $index;
    private $ranker;
    private $store;
    private $queue;

    public function __construct(Index $index, Ranker $ranker, Store $store, Queue $queue)
    {
        $this->index = $index;
        $this->ranker = $ranker;
        $this->store = $store;
        $this->queue = $queue;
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
        $row = $this->store->get($id);
        if (!$row || (int) $row['updated_at'] < time() - DAY_IN_SECONDS) {
            $this->queue->enqueue($id, 'refresh', [], false);
        }
        return $row ? $row['scores'] : [];
    }

    public function refresh(int $id): bool
    {
        $sourceDocument = $this->index->document($id);
        if (!Index::eligible(get_post($id))) {
            $this->store->remove($id);
            return true;
        }
        if (!$sourceDocument) {
            $this->queue->enqueue($id, 'index', [], false);
            return true;
        }
        $stats = $this->index->statistics();
        $matches = $this->index->matches($id, $sourceDocument);
        $ranked = $this->compute($matches, $stats);
        $scores = $ranked['scores'];
        $details = $ranked['details'];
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
            $allTerms = wp_get_object_terms($query->posts, ['category', 'post_tag'], ['fields' => 'all_with_object_id']);
            $candidateTerms = [];
            if (!is_wp_error($allTerms)) {
                foreach ($allTerms as $term) {
                    $candidateTerms[$term->object_id][] = $term->term_taxonomy_id;
                }
            }
            $languages = $this->index->languages(array_map('intval', array_keys($candidateTerms)));
            foreach ($candidateTerms as $candidate => $other) {
                if (($languages[$candidate] ?? '') !== $sourceDocument['language']) { continue; }
                $intersection = count(array_intersect($sourceTerms, $other));
                $union = count(array_unique(array_merge($sourceTerms, $other)));
                $scores[$candidate] = ($scores[$candidate] ?? 0) + 1.5 * $intersection / max(1, $union);
                $details[$candidate]['taxonomy'] = $intersection;
            }
        }
        unset($scores[$id]);
        $ids = $this->ranker->order($scores, [], 'automatic', 60);
        $ids = $this->ranker->diversify($ids, $this->index->signatures($ids));
        $scores = array_intersect_key($scores, array_fill_keys($ids, true));
        $contexts = ['content' => hash('sha256', get_post_field('post_content', $id)), 'slots' => []];
        $settings = Plugin::effective($id);
        $contexts['layout'] = [(int) $settings['gap'], min((int) $settings['count'], (int) $settings['inline_max'])];
        if ($settings['automatic'] && 'inline' === $settings['placement'] && Plugin::canPlaceInSource($id)) {
            $post = get_post($id);
            $html = has_blocks($post->post_content) ? $post->post_content : wpautop($post->post_content);
            foreach (Paragraphs::select(Paragraphs::scan($html), $settings['gap'], min($settings['count'], $settings['inline_max'])) as $slot) {
                $context = $this->compute($this->index->textMatches($slot['heading'], '', $slot['text'], $sourceDocument['language'], $id), $stats);
                $ids = $this->ranker->order($context['scores'], [], 'automatic', 12);
                $ids = $this->ranker->diversify($ids, $this->index->signatures($ids), 12);
                $contexts['slots'][$slot['key']] = array_intersect_key($context['scores'], array_fill_keys($ids, true));
            }
        }
        return $this->store->put($id, $sourceDocument['content_hash'], $scores, (int) $stats['revision'], $details, $contexts);
    }

    public function compute(array $matches, array $stats): array
    {
        $scores = $details = [];
        foreach ($matches['documents'] as $candidate => $document) {
            $scores[$candidate] = $this->ranker->scoreFields($matches['query'], $document['fields'], $matches['df'], (int) $stats['count'], $stats['averages'], $document['lengths'], $matches['titles']);
            $overlap = [];
            foreach ($matches['query'] as $term => $weight) {
                if (!empty($document['fields']['title'][$term]) || !empty($document['fields']['excerpt'][$term]) || !empty($document['fields']['body'][$term])) { $overlap[] = $term; }
            }
            $details[$candidate] = ['terms' => array_slice($overlap, 0, 6), 'title' => count(array_intersect(array_keys($matches['titles']), array_keys(array_filter($document['fields']['title'])))), 'taxonomy' => 0];
        }
        return ['scores' => $scores, 'details' => $details];
    }

    public function explanations(int $id): array
    {
        $row = $this->store->get($id);
        return $row ? ($row['details'] ?? []) : [];
    }

    public function get(int $id, string $mode = 'hybrid', int $limit = 3): array
    {
        if ($id < 1 || !Index::eligible(get_post($id))) {
            return [];
        }
        $scores = 'manual' === $mode ? [] : $this->scores($id);
        $row = 'manual' === $mode ? null : $this->store->get($id);
        $fallbackLanguage = Language::normalize(get_locale()) ?: 'en';
        $sourceLanguage = Index::language(get_post($id), !empty($row['source_language']) ? $row['source_language'] : $fallbackLanguage);
        $manual = $this->manual($id);
        $scores = array_diff_key($scores, array_fill_keys($this->dismissed($id), true));
        // Sort and discard zero-score candidates before hydrating any WordPress posts.
        $ids = $this->ranker->order($scores, $manual, $mode, 60);
        return $this->hydrate($ids, $id, $mode, $manual, $sourceLanguage, max(1, min(12, $limit)));
    }

    private function hydrate(array $ids, int $id, string $mode, array $manual, string $sourceLanguage, int $limit): array
    {
        $fallbackLanguage = Language::normalize(get_locale()) ?: 'en';
        $result = [];
        $limit = max(1, min(156, $limit));
        foreach (array_chunk($ids, 24) as $chunk) {
            $query = new \WP_Query(['post__in' => $chunk, 'post_type' => Index::types(), 'post_status' => 'publish',
                'has_password' => false, 'posts_per_page' => count($chunk), 'no_found_rows' => true,
                'update_post_term_cache' => false, 'orderby' => 'post__in']);
            $languages = $this->index->languages($chunk);
            $posts = [];
            foreach ($query->posts as $post) {
                $posts[$post->ID] = $post;
            }
            foreach ($chunk as $candidate) {
                if ($candidate !== $id && isset($posts[$candidate]) && Index::eligible($posts[$candidate]) && (('automatic' !== $mode && in_array($candidate, $manual, true)) || Index::language($posts[$candidate], !empty($languages[$candidate]) ? $languages[$candidate] : $fallbackLanguage) === $sourceLanguage)) {
                    $result[] = $posts[$candidate];
                    if (count($result) >= $limit) {
                        return $result;
                    }
                }
            }
        }
        return $result;
    }

    public function dismissed(int $id): array
    {
        return array_slice(array_values(array_filter(array_map('absint', (array) get_post_meta($id, '_rlic_dismissed', true)))), 0, 200);
    }

    /** Ephemeral query only: unsaved content is never persisted or added to the public index. */
    public function draft(int $id, string $title, string $body, string $language = '', ?array $dismissed = null): array
    {
        $language = Language::normalize($language) ?: Language::infer($title . ' ' . $body, Index::language(get_post($id)));
        $stats = $this->index->statistics();
        $ranked = $this->compute($this->index->textMatches($title, '', $body, $language, $id), $stats);
        $scores = array_diff_key($ranked['scores'], array_fill_keys($dismissed ?? $this->dismissed($id), true));
        $ids = $this->ranker->order($scores, [], 'automatic', 60);
        $ids = $this->ranker->diversify($ids, $this->index->signatures($ids));
        $posts = $this->hydrate($ids, $id, 'automatic', [], $language, 12);
        return ['posts' => $posts, 'details' => array_intersect_key($ranked['details'], array_fill_keys(wp_list_pluck($posts, 'ID'), true))];
    }

    /** No retrieval/scoring here: use only the worker's durable paragraph lists. */
    public function inline(int $id, string $html, array $settings): string
    {
        if (!Index::eligible(get_post($id))) { return $html; }
        $row = $this->store->get($id);
        $contexts = $row['contexts'] ?? [];
        if (($contexts['content'] ?? '') !== hash('sha256', get_post_field('post_content', $id)) || ($contexts['layout'] ?? []) !== [(int) $settings['gap'], min((int) $settings['count'], (int) $settings['inline_max'])]) {
            $this->queue->enqueue($id, 'refresh', [], false);
            return $html . $this->render($id, $settings['mode'], $settings['count']);
        }
        $slots = Paragraphs::select(Paragraphs::scan($html), $settings['gap'], min($settings['count'], $settings['inline_max']));
        if (!$slots) { return $html . $this->render($id, $settings['mode'], $settings['count']); }
        $manual = 'automatic' === $settings['mode'] ? [] : $this->manual($id);
        $dismissed = array_fill_keys($this->dismissed($id), true);
        $lists = $all = [];
        foreach ($slots as $slot) {
            $scores = 'manual' === $settings['mode'] ? [] : array_diff_key($contexts['slots'][$slot['key']] ?? [], $dismissed);
            $lists[$slot['key']] = $this->ranker->order($scores, $manual, $settings['mode'], 60);
            $all = array_merge($all, $lists[$slot['key']]);
        }
        $language = Index::language(get_post($id), $row['source_language'] ?: (Language::normalize(get_locale()) ?: 'en'));
        $posts = $this->hydrate(array_values(array_unique($all)), $id, $settings['mode'], $manual, $language, 156);
        $posts = array_column($posts, null, 'ID');
        $used = []; $insertions = []; $origin = home_url('/'); $links = Paragraphs::links($html, $origin);
        foreach ($slots as $slot) {
            foreach ($lists[$slot['key']] as $target) {
                if (isset($used[$target]) || !isset($posts[$target]) || Paragraphs::linked($links, get_permalink($posts[$target]), $target, $origin)) { continue; }
                $used[$target] = true;
                $insertions[$slot['offset']] = '<p class="rlic_tareqanwar_link rlic-inline">' . esc_html($settings['label']) . ': <a href="' . esc_url(get_permalink($posts[$target])) . '">' . esc_html(get_the_title($posts[$target])) . '</a></p>';
                break;
            }
        }
        return Paragraphs::insert($html, $insertions);
    }

    public function render(int $id, string $mode = 'hybrid', int $count = 3, string $label = ''): string
    {
        $posts = $this->get($id, $mode, $count);
        if (!$posts) {
            return '';
        }
        $settings = Plugin::settings();
        $label = '' === $label ? $settings['label'] : $label;
        $html = '<aside class="rlic-related" aria-label="' . esc_attr($label) . '"><h2 class="rlic-related__heading">' . esc_html($label) . '</h2><ul class="rlic-related__list" role="list">';
        foreach ($posts as $post) {
            $html .= '<li><a class="rlic-related__link" href="' . esc_url(get_permalink($post)) . '"><span class="rlic-related__title">' . esc_html(get_the_title($post) ?: __('Untitled', 'related-links-inside-content')) . '</span><span class="rlic-related__arrow" aria-hidden="true">→</span></a></li>';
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
