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
        wp_nonce_field('rlic_save', 'rlic_nonce');
        $pins = $this->recommendations->manual((int) $post->ID);
        echo '<div class="rlic-editor" data-post="' . esc_attr($post->ID) . '"><p>' . esc_html__('Choose and order up to 12 links. Hybrid mode uses these first, then fills remaining places with content matches. Preview suggestions from your current draft without publishing. Save the post to keep editorial controls.', 'related-links-inside-content') . '</p>';
        echo '<input type="hidden" name="rlic_manual" id="rlic-manual" value="' . esc_attr(implode(',', $pins)) . '"><ol id="rlic-pins">';
        foreach ($pins as $id) {
            $target = get_post($id);
            echo '<li data-id="' . esc_attr($id) . '" data-title="' . esc_attr(Index::eligible($target) ? get_the_title($target) : __('Unavailable post', 'related-links-inside-content')) . '"></li>';
        }
        echo '</ol><input type="hidden" name="rlic_dismissed" id="rlic-dismissed" value="' . esc_attr(implode(',', $this->recommendations->dismissed($post->ID))) . '"><input type="hidden" name="rlic_feedback" id="rlic-feedback" value="' . esc_attr(wp_json_encode(get_post_meta($post->ID, '_rlic_feedback', true) ?: new \stdClass())) . '"><p><label for="rlic-search">' . esc_html__('Find a post or page', 'related-links-inside-content') . '</label><br><input type="search" id="rlic-search" class="widefat" autocomplete="off"></p><button type="button" class="button" id="rlic-suggest">' . esc_html__('Refresh automatic suggestions', 'related-links-inside-content') . '</button><label><input type="checkbox" id="rlic-live"> ' . esc_html__('Refresh suggestions as I write', 'related-links-inside-content') . '</label><p id="rlic-status" role="status" aria-live="polite"></p><ul id="rlic-results"></ul>';
        echo '<p><button type="button" class="button" id="rlic-reset-dismissed">' . esc_html__('Reset dismissed suggestions', 'related-links-inside-content') . '</button></p>';
        echo '<p><label for="rlic-post-mode">' . esc_html__('Mode for this post', 'related-links-inside-content') . '</label> <select name="rlic_mode" id="rlic-post-mode">';
        foreach (['' => __('Use site default', 'related-links-inside-content'), 'hybrid' => __('Hybrid', 'related-links-inside-content'), 'manual' => __('Manual', 'related-links-inside-content'), 'automatic' => __('Automatic', 'related-links-inside-content')] as $value => $label) { echo '<option value="' . esc_attr($value) . '" ' . selected(get_post_meta($post->ID, '_rlic_mode', true), $value, false) . '>' . esc_html($label) . '</option>'; }
        echo '</select></p><p><label for="rlic-post-count">' . esc_html__('Link count for this post (0 = site default)', 'related-links-inside-content') . '</label> <input type="number" min="0" max="12" name="rlic_count" id="rlic-post-count" value="' . esc_attr((int) get_post_meta($post->ID, '_rlic_count', true)) . '"></p><p><label for="rlic-language">' . esc_html__('Content language (blank = detect/integrate)', 'related-links-inside-content') . '</label> <input type="text" maxlength="32" name="rlic_language" id="rlic-language" placeholder="en, fr, bn…" value="' . esc_attr(get_post_meta($post->ID, '_rlic_language', true)) . '"></p>';
        foreach (['_rlic_exclude' => __('Exclude this post from recommendations', 'related-links-inside-content'), '_rlic_disable_auto' => __('Disable automatic placement on this post', 'related-links-inside-content')] as $key => $label) {
            echo '<p><label><input type="checkbox" name="' . esc_attr($key) . '" value="1" ' . checked(get_post_meta($post->ID, $key, true), '1', false) . '> ' . esc_html($label) . '</label></p>';
        }
        echo '<p>' . esc_html__('Insert the Related Links block, or use this shortcode anywhere:', 'related-links-inside-content') . ' <code>[rlic_related_posts mode="hybrid" count="3"]</code></p><p>' . esc_html__('Legacy shortcodes use the first three manual links.', 'related-links-inside-content') . '</p></div>';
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
        wp_enqueue_style('rlic-editor', plugin_dir_url(RLIC_FILE) . 'assets/editor.css', [], RLIC_VERSION);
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
        $stats = $this->index->statistics();
        $health = $this->health();
        $status = $health['failed'] ? __('needs attention — failed tasks', 'related-links-inside-content') : (($health['scanning'] || $health['pending'] || $health['running']) ? __('processing background tasks', 'related-links-inside-content') : __('ready', 'related-links-inside-content'));
        echo '<div class="wrap"><h1>' . esc_html__('Related Links Inside Content', 'related-links-inside-content') . '</h1><p>' . esc_html__('Thoughtful internal links. Your content stays on your server.', 'related-links-inside-content') . '</p><form action="options.php" method="post">';
        settings_fields('rlic');
        echo '<table class="form-table"><tr><th><label for="rlic-label">' . esc_html__('Heading', 'related-links-inside-content') . '</label></th><td><input id="rlic-label" name="rlic_settings[label]" class="regular-text" value="' . esc_attr($settings['label']) . '"></td></tr><tr><th><label for="rlic-count">' . esc_html__('Number of links', 'related-links-inside-content') . '</label></th><td><input type="number" min="1" max="12" id="rlic-count" name="rlic_settings[count]" value="' . esc_attr($settings['count']) . '"></td></tr><tr><th><label for="rlic-mode">' . esc_html__('Default mode', 'related-links-inside-content') . '</label></th><td><select name="rlic_settings[mode]" id="rlic-mode">';
        foreach (['hybrid' => __('Hybrid: manual first, then automatic', 'related-links-inside-content'), 'manual' => __('Manual only', 'related-links-inside-content'), 'automatic' => __('Automatic content matching', 'related-links-inside-content')] as $key => $label) {
            echo '<option value="' . esc_attr($key) . '" ' . selected($settings['mode'], $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></td></tr><tr><th>' . esc_html__('Automatic placement', 'related-links-inside-content') . '</th><td><label><input type="checkbox" name="rlic_settings[automatic]" value="1" ' . checked($settings['automatic'], 1, false) . '> ' . esc_html__('Append related links to posts and pages', 'related-links-inside-content') . '</label><p class="description">' . esc_html__('Off by default. Explicit blocks or shortcodes prevent duplicate automatic insertion.', 'related-links-inside-content') . '</p></td></tr></table>';
        echo '<table class="form-table"><tr><th><label for="rlic-placement">' . esc_html__('Placement', 'related-links-inside-content') . '</label></th><td><select id="rlic-placement" name="rlic_settings[placement]">';
        foreach (['end' => __('End of content', 'related-links-inside-content'), 'inline' => __('Between relevant paragraphs', 'related-links-inside-content')] as $value => $label) { echo '<option value="' . esc_attr($value) . '" ' . selected($settings['placement'], $value, false) . '>' . esc_html($label) . '</option>'; }
        echo '</select></td></tr><tr><th><label for="rlic-gap">' . esc_html__('Paragraph spacing', 'related-links-inside-content') . '</label></th><td><input id="rlic-gap" type="number" min="2" max="20" name="rlic_settings[gap]" value="' . esc_attr($settings['gap']) . '"></td></tr><tr><th><label for="rlic-inline-max">' . esc_html__('Maximum inline links', 'related-links-inside-content') . '</label></th><td><input id="rlic-inline-max" type="number" min="1" max="12" name="rlic_settings[inline_max]" value="' . esc_attr($settings['inline_max']) . '"><p class="description">' . esc_html__('One relevant link per selected paragraph. Nested layouts, lists, quotes and code are skipped. Existing links and repeated destinations are omitted. Background work prepares paragraph matches.', 'related-links-inside-content') . '</p></td></tr></table>';
        submit_button();
        $status_message = sprintf(
            /* translators: 1: number of indexed posts, 2: background index status. */
            __('Indexed public posts/pages: %1$d. Status: %2$s.', 'related-links-inside-content'),
            (int) $stats['count'],
            $status
        );
        echo '</form><hr><h2>' . esc_html__('Content index', 'related-links-inside-content') . '</h2><p>' . esc_html($status_message) . '</p><form action="' . esc_url(admin_url('admin-post.php')) . '" method="post"><input type="hidden" name="action" value="rlic_rebuild">';
        wp_nonce_field('rlic_rebuild');
        submit_button(__('Rebuild content index', 'related-links-inside-content'), 'secondary');
        echo '</form><div id="rlic-health" role="status" aria-live="polite"></div><form action="' . esc_url(admin_url('admin-post.php')) . '" method="post"><input type="hidden" name="action" value="rlic_retry">';
        wp_nonce_field('rlic_retry');
        submit_button(__('Retry failed tasks', 'related-links-inside-content'), 'secondary');
        echo '</form><p>' . esc_html__('Automatic suggestions use field-normalized BM25F text relevance and shared categories/tags. Unrelated results are omitted. Indexing requires working WP-Cron; large sites should run WordPress Cron from their existing scheduler.', 'related-links-inside-content') . '</p></div>';
    }
}
