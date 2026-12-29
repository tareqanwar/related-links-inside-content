<?php

namespace RLIC;

/** Application boundary: WordPress hooks, permissions, settings and editor UI. */
final class Plugin
{
    private $index;
    private $recommendations;
    private $queue;
    private $worker;

    public function __construct(Index $index, Recommendations $recommendations, Queue $queue, Worker $worker)
    {
        $this->index = $index;
        $this->recommendations = $recommendations;
        $this->queue = $queue;
        $this->worker = $worker;
    }

    public function boot(): void
    {
        if (get_option('rlic_schema') !== RLIC_SCHEMA) {
            Index::install();
        }
        if (get_option('rlic_index_running') || get_option('rlic_work_pending')) {
            $this->queue->schedule();
        }
        add_action('rlic_index_batch', [$this->worker, 'run'], 10, 0);
        add_action('wp_after_insert_post', [$this->index, 'request']);
        add_action('pll_save_post', [$this->index, 'request'], 30);
        add_action('wpml_set_element_language_details', function ($args) { if (is_array($args) && !empty($args['element_id']) && strpos($args['element_type'] ?? '', 'post') === 0) { $this->index->request((int) $args['element_id']); } }, 100);
        add_action('deleted_post', function ($id, $post) {
            if ($post && in_array($post->post_type, Index::types(), true)) {
                $this->queue->enqueue((int) $id);
            }
        }, 10, 2);
        add_action('set_object_terms', function ($id) {
            $this->index->request((int) $id);
        });
        foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
            add_action($hook, function ($meta_id, $post_id, $key) {
                if (in_array($key, ['_rlic_count', '_rlic_disable_auto'], true) && Index::eligible(get_post($post_id))) { $this->queue->enqueue((int) $post_id, 'refresh'); }
                if (in_array($key, ['_rlic_exclude', '_rlic_language'], true)) {
                    $this->index->request((int) $post_id);
                }
            }, 10, 3);
        }
        add_action('init', [$this, 'register']);
        add_action('rest_api_init', [$this, 'routes']);
        add_action('add_meta_boxes', [$this, 'metaBoxes']);
        add_action('save_post', [$this, 'save']);
        add_action('media_buttons', [$this, 'classicButton'], 20);
        add_action('update_option_rlic_settings', function ($old, $new) {
            if (array_intersect_key((array) $old, array_flip(['automatic','placement','gap','inline_max','count'])) !== array_intersect_key((array) $new, array_flip(['automatic','placement','gap','inline_max','count']))) { $this->queue->refreshStored(); }
        }, 10, 2);
        add_action('admin_enqueue_scripts', [$this, 'adminAssets']);
        add_action('wp_enqueue_scripts', [$this, 'styles']);
        add_action('admin_menu', function () {
            add_options_page(__('Related Links', 'related-links-inside-content'), __('Related Links', 'related-links-inside-content'), 'manage_options', 'rlic-settings', [$this, 'settingsPage']);
        });
        add_action('admin_init', function () {
            register_setting('rlic', 'rlic_settings', ['type' => 'array', 'sanitize_callback' => [$this, 'sanitizeSettings']]);
        });
        add_action('admin_post_rlic_rebuild', [$this, 'rebuild']);
        add_action('admin_post_rlic_retry', [$this, 'retry']);
        add_filter('the_content', [$this, 'append'], 20);
        add_filter('plugin_action_links_' . plugin_basename(RLIC_FILE), function ($links) {
            array_unshift($links, '<a href="' . esc_url(admin_url('options-general.php?page=rlic-settings')) . '">' . esc_html__('Settings', 'related-links-inside-content') . '</a>');
            return $links;
        });
    }

    public static function settings(): array
    {
        $saved = get_option('rlic_settings', []);
        return wp_parse_args(is_array($saved) ? $saved : [], ['label' => get_option('rlic-tareqanwar-releted-story-text') ?: __('Related Story', 'related-links-inside-content'), 'count' => 3, 'mode' => 'hybrid', 'automatic' => 0, 'placement' => 'end', 'gap' => 3, 'inline_max' => 3]);
    }

    public function sanitizeSettings($input): array
    {
        $input = is_array($input) ? $input : [];
        return ['label' => sanitize_text_field(is_scalar($input['label'] ?? '') ? (string) ($input['label'] ?? '') : '') ?: __('Related Story', 'related-links-inside-content'),
            'count' => max(1, min(12, absint($input['count'] ?? 3))),
            'mode' => in_array($input['mode'] ?? '', ['manual', 'automatic', 'hybrid'], true) ? $input['mode'] : 'hybrid',
            'automatic' => empty($input['automatic']) ? 0 : 1,
            'placement' => 'inline' === ($input['placement'] ?? '') ? 'inline' : 'end',
            'gap' => max(2, min(20, absint($input['gap'] ?? 3))),
            'inline_max' => max(1, min(12, absint($input['inline_max'] ?? 3)))];
    }

    public static function effective(int $id): array
    {
        $settings = self::settings();
        $mode = get_post_meta($id, '_rlic_mode', true);
        if (in_array($mode, ['manual','automatic','hybrid'], true)) { $settings['mode'] = $mode; }
        $count = (int) get_post_meta($id, '_rlic_count', true);
        if ($count > 0) { $settings['count'] = min(12, $count); }
        return $settings;
    }

    public function classicButton(string $editor = 'content'): void
    {
        $screen = get_current_screen();
        if (!$screen || !in_array($screen->post_type, Index::types(), true) || $screen->is_block_editor()) { return; }
        echo '<button type="button" class="button rlic-classic-insert" data-editor="' . esc_attr($editor) . '">' . esc_html__('Insert Related Links', 'related-links-inside-content') . '</button>';
    }

    public function register(): void
    {
        $url = plugin_dir_url(RLIC_FILE);
        wp_register_style('rlic', $url . 'assets/style.css', [], RLIC_VERSION);
        wp_register_script('rlic-block', $url . 'assets/block.js', ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render'], RLIC_VERSION, true);
        wp_set_script_translations('rlic-block', 'related-links-inside-content');
        register_block_type(__DIR__ . '/../assets/block', ['render_callback' => function ($attributes, $content, $block) {
            $id = (int) ($block->context['postId'] ?? get_the_ID());
            return $this->recommendations->render($id, $attributes['mode'] ?? 'hybrid', (int) ($attributes['count'] ?? 3), $attributes['label'] ?? '');
        }]);
        foreach (['rlic_related_posts', 'rlic'] as $tag) {
            add_shortcode($tag, function ($attributes) use ($tag) {
                $attributes = is_array($attributes) ? $attributes : [];
                $id = isset($attributes['post_id']) ? absint($attributes['post_id']) : (int) get_the_ID();
                $settings = self::effective($id);
                $attributes = shortcode_atts(['mode' => $settings['mode'], 'count' => $settings['count'], 'label' => '', 'post_id' => $id], $attributes, $tag);
                return $this->recommendations->render($id, (string) $attributes['mode'], (int) $attributes['count'], (string) $attributes['label']);
            });
        }
        foreach (['one', 'two', 'three'] as $slot) {
            add_shortcode('rlic_related_post_' . $slot, function () use ($slot) {
                return $this->recommendations->legacy($slot);
            });
        }
    }

    public function styles(): void
    {
        if (is_singular(Index::types())) {
            wp_enqueue_style('rlic', plugin_dir_url(RLIC_FILE) . 'assets/style.css', [], RLIC_VERSION);
        }
    }

    public static function canPlaceInSource(int $id): bool
    {
        $post = get_post($id);
        return Index::eligible($post) && !get_post_meta($id, '_rlic_disable_auto', true)
            && !has_block('rlic/related-posts', $post) && !has_shortcode($post->post_content, 'rlic_related_posts')
            && !has_shortcode($post->post_content, 'rlic') && !preg_match('/\[rlic_related_post_(one|two|three)\b/', $post->post_content);
    }

    public function append(string $content): string
    {
        $id = (int) get_the_ID();
        $settings = self::effective($id);
        if (
            !$settings['automatic'] || is_admin() || is_feed() || !is_singular(Index::types()) || !in_the_loop() || !is_main_query()
            || !self::canPlaceInSource($id)
        ) {
            return $content;
        }
        if ('inline' === $settings['placement']) { return $this->recommendations->inline($id, $content, $settings); }
        return $content . $this->recommendations->render($id, $settings['mode'], (int) $settings['count']);
    }

    public function routes(): void
    {
        register_rest_route('rlic/v1', '/status', ['methods' => 'GET', 'permission_callback' => static function () {
            return current_user_can('manage_options');
        }, 'callback' => [$this, 'health']]);
        register_rest_route('rlic/v1', '/preview/(?P<id>\d+)', ['methods' => 'POST', 'permission_callback' => static function ($request) {
            return current_user_can('edit_post', absint($request['id']));
        }, 'callback' => [$this, 'preview'], 'args' => [
            'title' => ['type' => 'string', 'default' => '', 'maxLength' => 1000],
            'content' => ['type' => 'string', 'default' => '', 'maxLength' => 65536],
            'language' => ['type' => 'string', 'default' => '', 'maxLength' => 32],
            'dismissed' => ['type' => 'array', 'default' => [], 'maxItems' => 200, 'items' => ['type' => 'integer', 'minimum' => 1]],
        ]]);
        register_rest_route('rlic/v1', '/search', ['methods' => 'GET', 'permission_callback' => static function ($request) {
            return current_user_can('edit_post', absint($request['post']));
        },
            'args' => ['post' => ['required' => true, 'type' => 'integer'], 'search' => ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field']],
            'callback' => [$this, 'search']]);
        register_rest_route('rlic/v1', '/suggestions/(?P<id>\d+)', ['methods' => 'GET', 'permission_callback' => static function ($request) {
            return current_user_can('edit_post', absint($request['id']));
        },
            'callback' => function ($request) {
                return array_map([$this, 'postSummary'], $this->recommendations->get(absint($request['id']), 'automatic', 12));
            }]);
    }

    public function preview($request)
    {
        if (strlen($request->get_body()) > 262144 || strlen($request['content']) > 65536 || strlen($request['title']) > 4000) { return new \WP_Error('rlic_too_large', __('Draft preview is limited to 64 KiB of content.', 'related-links-inside-content'), ['status' => 413]); }
        $post = get_post(absint($request['id']));
        if (!$post || !in_array($post->post_type, Index::types(), true)) { return new \WP_Error('rlic_invalid_source', __('Unsupported source.', 'related-links-inside-content'), ['status' => 400]); }
        $result = $this->recommendations->draft($post->ID, $request['title'], $request['content'], $request['language'], array_map('absint', $request['dismissed']));
        return array_map(function ($post) use ($result) { return $this->postSummary($post) + ['reason' => $result['details'][$post->ID] ?? []]; }, $result['posts']);
    }

    public function postSummary($post): array
    {
        return ['id' => (int) $post->ID, 'title' => html_entity_decode(wp_strip_all_tags(get_the_title($post)), ENT_QUOTES, 'UTF-8'), 'url' => get_permalink($post)];
    }

    public function search($request): array
    {
        $search = (string) $request['search'];
        if (strlen(trim($search)) < 2) {
            return [];
        }
        $query = new \WP_Query(['s' => $search, 'post_type' => Index::types(), 'post_status' => 'publish', 'has_password' => false, 'post__not_in' => [absint($request['post'])], 'posts_per_page' => 20, 'no_found_rows' => true,
            'meta_query' => ['relation' => 'OR', ['key' => '_rlic_exclude', 'compare' => 'NOT EXISTS'], ['key' => '_rlic_exclude', 'value' => '0']]]);
        return array_values(array_map([$this, 'postSummary'], array_filter($query->posts, ['RLIC\\Index', 'eligible'])));
    }

    public function metaBoxes(): void
    {
        foreach (Index::types() as $type) {
            add_meta_box('rlic-editor', __('Related Links', 'related-links-inside-content'), [$this, 'editor'], $type, 'normal', 'default', ['__block_editor_compatible_meta_box' => true]);
        }
    }

    public function editor($post): void
    {
        $pins = $this->recommendations->manual((int) $post->ID);
        $selected = [];
        foreach ($pins as $id) {
            $target = get_post($id);
            $eligible = Index::eligible($target);
            $selected[] = $eligible ? $this->postSummary($target) : ['id' => $id, 'title' => __('Unavailable post', 'related-links-inside-content'), 'url' => ''];
        }
        $siteSettings = self::settings();
        $dismissed = $this->recommendations->dismissed($post->ID);
        $effective = self::effective((int) $post->ID);
        $modeLabels = ['hybrid' => __('Hybrid', 'related-links-inside-content'), 'manual' => __('Manual', 'related-links-inside-content'), 'automatic' => __('Automatic', 'related-links-inside-content')];
        /* translators: 1: selection mode, 2: number of displayed links. */
        $modeSummary = sprintf(__('%1$s · %2$s', 'related-links-inside-content'), $modeLabels[$effective['mode']], sprintf(_n('%d link', '%d links', $effective['count'], 'related-links-inside-content'), $effective['count']));
        $values = ['mode' => get_post_meta($post->ID, '_rlic_mode', true), 'count' => (int) get_post_meta($post->ID, '_rlic_count', true),
            'language' => get_post_meta($post->ID, '_rlic_language', true), 'feedback' => get_post_meta($post->ID, '_rlic_feedback', true),
            '_rlic_exclude' => get_post_meta($post->ID, '_rlic_exclude', true), '_rlic_disable_auto' => get_post_meta($post->ID, '_rlic_disable_auto', true)];
        $customized = $values['mode'] || $values['count'] || $values['language'] || $values['_rlic_exclude'] || $values['_rlic_disable_auto'];
        require __DIR__ . '/views/editor.php';
    }

    public function save(int $id): void
    {
        if (
            wp_is_post_revision($id) || wp_is_post_autosave($id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !current_user_can('edit_post', $id)
            || !isset($_POST['rlic_nonce']) || !is_string($_POST['rlic_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rlic_nonce'])), 'rlic_save') || !isset($_POST['rlic_manual']) || !is_string($_POST['rlic_manual'])
        ) {
            return;
        }
        $manualInput = sanitize_text_field(wp_unslash($_POST['rlic_manual']));
        if (strlen($manualInput) > 4096) { return; }
        $ids = array_slice(array_values(array_unique(array_filter(array_map('absint', explode(',', $manualInput, 61)), static function ($target) use ($id) { return $target > 0 && $target !== $id; }))), 0, 60);
        if ($ids) {
            $targets = new \WP_Query(['post__in' => $ids, 'post_type' => Index::types(), 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => count($ids), 'no_found_rows' => true, 'update_post_term_cache' => false]);
            $eligible = array_fill_keys(wp_list_pluck(array_filter($targets->posts, ['RLIC\\Index', 'eligible']), 'ID'), true);
            $ids = array_values(array_filter($ids, static function ($target) use ($eligible) { return isset($eligible[$target]); }));
        }
        $ids = array_slice($ids, 0, 12);
        update_post_meta($id, '_rlic_manual', $ids);
        foreach (['one', 'two', 'three'] as $i => $slot) {
            update_post_meta($id, 'rlic_tareqanwar_post_link_' . $slot, $ids[$i] ?? 0);
        }
        if (isset($_POST['rlic_dismissed']) && is_string($_POST['rlic_dismissed'])) {
            $dismissed = array_slice(array_values(array_unique(array_filter(array_map('absint', explode(',', sanitize_text_field(wp_unslash($_POST['rlic_dismissed']))))))), 0, 200);
            update_post_meta($id, '_rlic_dismissed', array_values(array_diff($dismissed, [$id])));
        }
        if (isset($_POST['rlic_feedback']) && is_string($_POST['rlic_feedback'])) {
            $feedbackJson = sanitize_text_field(wp_unslash($_POST['rlic_feedback']));
            $feedback = strlen($feedbackJson) <= 8192 ? json_decode($feedbackJson, true) : []; $clean = [];
            foreach (array_slice(is_array($feedback) ? $feedback : [], 0, 200, true) as $target => $grade) { if (absint($target) && is_int($grade) && $grade >= 0 && $grade <= 3) { $clean[absint($target)] = $grade; } }
            update_post_meta($id, '_rlic_feedback', $clean);
        }
        if (isset($_POST['rlic_mode']) && is_string($_POST['rlic_mode'])) { $mode = sanitize_text_field(wp_unslash($_POST['rlic_mode'])); update_post_meta($id, '_rlic_mode', in_array($mode, ['manual','automatic','hybrid'], true) ? $mode : ''); }
        if (isset($_POST['rlic_count']) && is_scalar($_POST['rlic_count'])) { update_post_meta($id, '_rlic_count', max(0, min(12, (int) $_POST['rlic_count']))); }
        if (isset($_POST['rlic_language']) && is_string($_POST['rlic_language'])) { update_post_meta($id, '_rlic_language', Language::normalize(sanitize_text_field(wp_unslash($_POST['rlic_language'])))); }
        if (Index::eligible(get_post($id))) { $this->queue->enqueue($id, 'refresh'); }
        foreach (['_rlic_exclude', '_rlic_disable_auto'] as $key) {
            update_post_meta($id, $key, isset($_POST[$key]) && '1' === $_POST[$key] ? '1' : '0');
        }
    }

    public function adminAssets(string $hook): void
    {
        if ('settings_page_rlic-settings' === $hook) {
            wp_enqueue_style('rlic-admin', plugin_dir_url(RLIC_FILE) . 'assets/admin.css', [], RLIC_VERSION);
            wp_enqueue_style('rlic');
            wp_enqueue_script('rlic-status', plugin_dir_url(RLIC_FILE) . 'assets/status.js', ['wp-api-fetch', 'wp-i18n'], RLIC_VERSION, true);
            wp_set_script_translations('rlic-status', 'related-links-inside-content');
            return;
        }
        $screen = get_current_screen();
        if (!in_array($hook, ['post.php', 'post-new.php'], true) || !$screen || !in_array($screen->post_type, Index::types(), true)) {
            return;
        }
        wp_enqueue_script('rlic-editor', plugin_dir_url(RLIC_FILE) . 'assets/editor.js', ['wp-api-fetch', 'wp-i18n'], RLIC_VERSION, true);
        wp_set_script_translations('rlic-editor', 'related-links-inside-content');
        wp_enqueue_style('rlic-admin', plugin_dir_url(RLIC_FILE) . 'assets/admin.css', [], RLIC_VERSION);
    }

    public function rebuild(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'related-links-inside-content'), '', ['response' => 403]);
        }
        check_admin_referer('rlic_rebuild');
        Index::rebuild();
        wp_safe_redirect(admin_url('options-general.php?page=rlic-settings&rebuilding=1'));
        exit;
    }

    public function health(): array
    {
        $jobs = $this->queue->status();
        if (get_option('rlic_rebuild_error')) {
            $jobs['errors'][] = ['post_id' => 0, 'kind' => 'rebuild', 'error' => get_option('rlic_rebuild_error')];
            $jobs['failed']++;
        }
        return ['indexed' => (int) $this->index->statistics()['count'], 'scanning' => (bool) (get_option('rlic_index_running') || get_option('rlic_rebuild_reconcile')),
            'scanned' => (int) get_option('rlic_rebuild_scanned', 0), 'pending' => $jobs['pending'], 'running' => $jobs['running'], 'failed' => $jobs['failed'], 'last_run' => $jobs['last_run'], 'stalled' => $jobs['stalled'], 'errors' => $jobs['errors']];
    }

    public function retry(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'related-links-inside-content'), '', ['response' => 403]);
        }
        check_admin_referer('rlic_retry');
        $this->queue->retry();
        wp_safe_redirect(admin_url('options-general.php?page=rlic-settings'));
        exit;
    }

    public function settingsPage(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $settings = self::settings();
        $health = $this->health();
        require __DIR__ . '/views/settings.php';
    }
}
