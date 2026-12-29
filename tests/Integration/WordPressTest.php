<?php

use PHPUnit\Framework\TestCase;
use RLIC\Index;
use RLIC\Plugin;
use RLIC\Ranker;
use RLIC\Recommendations;
use RLIC\Tokenizer;

/** Runs exclusively against the explicitly configured disposable WordPress database. */
final class WordPressTest extends TestCase
{
    private $index;
    private $recommendations;
    private $plugin;
    private $ids = [];
    private $source;
    private $related;
    private $other;
    public static function setUpBeforeClass(): void
    {
        $path = getenv('RLIC_WP_PATH');
        if (!$path || !is_file($path . '/wp-load.php')) {
            self::markTestSkipped('Set RLIC_WP_PATH to a disposable WordPress install.');
        }
        if ('1' !== getenv('RLIC_TEST_DISPOSABLE')) {
            throw new RuntimeException('Integration tests require RLIC_TEST_DISPOSABLE=1.');
        }
        require_once $path . '/wp-load.php';
        require_once ABSPATH . 'wp-admin/includes/template.php';
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        if (!class_exists(Index::class)) {
            throw new RuntimeException('Activate related-links-inside-content in the disposable installation first.');
        }
    }
    protected function setUp(): void
    {
        global $wpdb;
        $this->index = new Index($wpdb, new Tokenizer());
        $this->recommendations = new Recommendations($this->index, new Ranker());
        $this->plugin = new Plugin($this->index, $this->recommendations);
        $this->source = $this->post('Solar panel battery storage', 'Solar panels convert sunlight into electricity. Solar battery storage powers homes overnight.');
        $this->related = $this->post('Solar battery storage installation', 'Solar panels and battery storage improve solar electricity at home.');
        $this->other = $this->post('Chocolate cake baking', 'Butter flour sugar chocolate oven baking dessert.');
        wp_set_current_user(1);
        delete_option('rlic_settings');
        $_POST = [];
    }
    private function post(string $title, string $content = '', array $extra = []): int
    {
        $id = wp_insert_post(array_merge(['post_title' => $title, 'post_content' => $content, 'post_status' => 'publish', 'post_type' => 'post'], $extra), true);
        $this->assertIsInt($id);
        $this->ids[] = $id;
        return $id;
    }
    protected function tearDown(): void
    {
        $_POST = [];
        foreach ($this->ids as $id) {
            wp_delete_post($id, true);
        }
        delete_option('rlic_settings');
        delete_option('rlic-tareqanwar-releted-story-text');
        delete_option('rlic_index_lock');
        wp_set_current_user(0);
        wp_reset_query();
    }
    public function testContentRankingPersistenceAndRefresh(): void
    {
        $automatic = $this->recommendations->get($this->source, 'automatic', 12);
        $this->assertIsArray(get_transient('rlic_scores_' . $this->source));
        $this->assertSame($this->related, $automatic[0]->ID);
        $this->assertNotContains($this->other, wp_list_pluck($automatic, 'ID'));
        wp_update_post(['ID' => $this->related, 'post_content' => 'Chocolate cake.', 'post_title' => 'Baking']);
        $this->assertNotContains($this->related, wp_list_pluck($this->recommendations->get($this->source, 'automatic', 12), 'ID'));
        $this->assertSame([], $this->index->matches(999999)['documents']);
        $this->assertGreaterThanOrEqual(3, $this->index->statistics()['count']);
    }
    public function testManualHybridOrderingClearingAndLegacyUpgrade(): void
    {
        update_post_meta($this->source, 'rlic_tareqanwar_post_link_one', $this->other);
        $this->assertSame([$this->other], $this->recommendations->manual($this->source));
        $this->assertSame([$this->other, $this->related], wp_list_pluck($this->recommendations->get($this->source, 'hybrid'), 'ID'));
        $_POST = ['rlic_nonce' => wp_create_nonce('rlic_save'), 'rlic_manual' => "$this->other,$this->related,$this->other,$this->source,999999"];
        $this->plugin->save($this->source);
        $this->assertSame([$this->other, $this->related], get_post_meta($this->source, '_rlic_manual', true));
        $this->assertSame((string) $this->related, get_post_meta($this->source, 'rlic_tareqanwar_post_link_two', true));
        $this->assertSame([$this->other, $this->related], wp_list_pluck($this->recommendations->get($this->source, 'manual'), 'ID'));
        global $post;
        $post = get_post($this->source);
        $_POST['rlic_manual'] = '';
        $this->plugin->save($this->source);
        $this->assertSame([], $this->recommendations->manual($this->source));
        $this->assertSame([], get_post_meta($this->source, '_rlic_manual', true));
        $this->assertSame('0', get_post_meta($this->source, 'rlic_tareqanwar_post_link_one', true));
    }
    public function testVisibilityIsRecheckedEvenWhenScoresCached(): void
    {
        $this->recommendations->get($this->source);
        foreach ([['post_status' => 'private'], ['post_status' => 'draft'], ['post_status' => 'publish', 'post_password' => 'secret']] as $change) {
            wp_update_post(array_merge(['ID' => $this->related], $change));
            update_post_meta($this->source, '_rlic_manual', [$this->related]);
            $this->assertSame([], $this->recommendations->get($this->source));
        }
        wp_update_post(['ID' => $this->related, 'post_status' => 'publish', 'post_password' => '']);
        $this->assertNotEmpty($this->recommendations->get($this->source));
        update_post_meta($this->related, '_rlic_exclude', '1');
        $this->assertSame([], $this->recommendations->get($this->source));
        delete_post_meta($this->related, '_rlic_exclude');
        $this->assertNotEmpty($this->recommendations->get($this->source));
        wp_trash_post($this->related);
        $this->assertSame([], $this->recommendations->get($this->source));
        $this->assertSame([], $this->recommendations->get(999999));
    }
    public function testNonceCapabilityAndAutosaveGuards(): void
    {
        update_post_meta($this->source, '_rlic_manual', [$this->other]);
        foreach ([[], ['rlic_nonce' => 'invalid', 'rlic_manual' => (string) $this->related], ['rlic_nonce' => ['bad'], 'rlic_manual' => '1'], ['rlic_nonce' => wp_create_nonce('rlic_save'), 'rlic_manual' => ['bad']]] as $payload) {
            $_POST = $payload;
            $this->plugin->save($this->source);
            $this->assertSame([$this->other], get_post_meta($this->source, '_rlic_manual', true));
        }
        wp_set_current_user(0);
        $_POST = ['rlic_nonce' => wp_create_nonce('rlic_save'), 'rlic_manual' => (string) $this->related];
        $this->plugin->save($this->source);
        $this->assertSame([$this->other], get_post_meta($this->source, '_rlic_manual', true));
        $revision = wp_insert_post(['post_title' => 'Revision', 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $this->source]);
        $this->ids[] = $revision;
        $this->plugin->save($revision);
        $this->assertSame('', get_post_meta($revision, '_rlic_manual', true));
    }
    public function testRestSearchAuthorizationAndResults(): void
    {
        do_action('rest_api_init');
        wp_set_current_user(0);
        $request = new WP_REST_Request('GET', '/rlic/v1/search');
        $request->set_param('post', $this->source);
        $request->set_param('search', 'Solar');
        $this->assertSame(401, rest_do_request($request)->get_status());
        wp_set_current_user(1);
        $response = rest_do_request($request);
        $this->assertSame(200, $response->get_status());
        $this->assertSame($this->related, $response->get_data()[0]['id']);
        $request->set_param('search', 'x');
        $this->assertSame([], rest_do_request($request)->get_data());
        $suggestions = rest_do_request(new WP_REST_Request('GET', '/rlic/v1/suggestions/' . $this->source));
        $this->assertSame($this->related, $suggestions->get_data()[0]['id']);
        update_post_meta($this->related, '_rlic_exclude', '1');
        $request->set_param('search', 'Solar');
        $this->assertSame([], rest_do_request($request)->get_data());
    }
    public function testEscapingBlockShortcodesAndSettings(): void
    {
        update_option('rlic-tareqanwar-releted-story-text', 'Old heading');
        $this->assertSame('Old heading', Plugin::settings()['label']);
        $this->assertSame(['label' => 'Title', 'count' => 12, 'mode' => 'hybrid', 'automatic' => 1], $this->plugin->sanitizeSettings(['label' => '<b>Title</b>', 'count' => 100, 'mode' => 'bad', 'automatic' => '1']));
        $this->assertSame('Related Story', $this->plugin->sanitizeSettings(null)['label']);
        $this->assertSame('manual', $this->plugin->sanitizeSettings(['mode' => 'manual'])['mode']);
        global $post;
        $post = get_post($this->source);
        setup_postdata($post);
        update_post_meta($this->source, 'rlic_tareqanwar_post_link_one', $this->related);
        $this->assertStringContainsString('Solar battery', do_shortcode('[rlic_related_post_one]'));
        $this->assertSame('', do_shortcode('[rlic_related_post_two]'));
        $this->assertStringContainsString('rlic-related', do_shortcode('[rlic_related_posts mode="automatic"]'));
        $this->assertStringContainsString('&lt;script&gt;', $this->recommendations->render($this->source, 'automatic', 3, '<script>bad</script>'));
        $this->assertStringContainsString('Solar battery', do_blocks('<!-- wp:rlic/related-posts {"mode":"automatic"} /-->'));
        ob_start();
        $this->plugin->editor($post);
        $editor = ob_get_clean();
        $this->assertStringContainsString('rlic-manual', $editor);
        ob_start();
        $this->plugin->settingsPage();
        $settings = ob_get_clean();
        $this->assertStringContainsString('rlic_settings[mode]', $settings);
        wp_set_current_user(0);
        ob_start();
        $this->plugin->settingsPage();
        $this->assertSame('', ob_get_clean());
    }
    public function testTaxonomySignalAndBackgroundRecovery(): void
    {
        $term = wp_insert_term('Renewable energy ' . $this->source, 'category');
        wp_set_post_categories($this->source, [$term['term_id']]);
        wp_set_post_categories($this->other, [$term['term_id']]);
        $this->assertContains($this->other, wp_list_pluck($this->recommendations->get($this->source, 'automatic', 12), 'ID'));
        wp_delete_term($term['term_id'], 'category');
        $this->index->remove($this->source);
        $this->assertSame([], $this->index->matches($this->source)['query']);
        update_option('rlic_index_cursor', 0);
        update_option('rlic_index_running', 1);
        update_option('rlic_index_lock', time());
        $this->index->batch();
        $this->assertSame(0, (int) get_option('rlic_index_cursor'));
        update_option('rlic_index_lock', time() - 400);
        $this->index->batch();
        $this->assertNotEmpty($this->index->matches($this->source)['query']);
        update_option('rlic_index_cursor', PHP_INT_MAX);
        $this->index->batch();
        $this->assertSame(0, (int) get_option('rlic_index_running'));
        $this->assertFalse(get_option('rlic_index_lock'));
    }
    public function testAutomaticPlacementAndDuplicateSuppression(): void
    {
        update_option('rlic_settings', ['automatic' => 1, 'mode' => 'automatic', 'count' => 3, 'label' => 'Read next']);
        $this->goToPost();
        $this->assertStringContainsString('Read next', $this->plugin->append('Content'));
        update_post_meta($this->source, '_rlic_disable_auto', '1');
        $this->assertSame('Content', $this->plugin->append('Content'));
        update_post_meta($this->source, '_rlic_disable_auto', '0');
        foreach (['[rlic_related_posts]', '[rlic_related_post_one]', '<!-- wp:rlic/related-posts /-->'] as $explicit) {
            wp_update_post(['ID' => $this->source, 'post_content' => $explicit]);
            $this->goToPost();
            $this->assertSame('Content', $this->plugin->append('Content'));
        }
        $this->plugin->styles();
        $this->assertTrue(wp_style_is('rlic', 'enqueued'));
    }
    public function testIndexInstallationEmptyTermsAndDatabaseFailureRecovery(): void
    {
        global $wpdb;
        Index::install();
        $this->assertSame(RLIC_VERSION, get_option('rlic_schema'));
        $this->assertNotFalse(wp_next_scheduled('rlic_index_batch'));
        $unique = $this->post('zqxvuniqueword', '');
        $this->assertSame([], $this->index->matches($unique)['documents']);
        $this->assertSame('', $this->recommendations->render($unique, 'automatic'));
        $before = $this->index->matches($this->source)['query'];
        $fault = static function ($query) use ($wpdb) {
            return 0 === strpos($query, "INSERT INTO {$wpdb->prefix}rlic_terms") ? 'INSERT INTO intentionally_missing_rlic_table VALUES (1)' : $query;
        };
        $suppressed = $wpdb->suppress_errors(true);
        add_filter('query', $fault);
        try {
            $this->assertFalse($this->index->update($this->source));
        } finally {
            remove_filter('query', $fault);
            $wpdb->suppress_errors($suppressed);
        }
        $this->assertSame($before, $this->index->matches($this->source)['query']);
        $this->assertSame(1, (int) get_option('rlic_index_running'));
        $this->assertTrue($this->index->update($this->source));
        $noTypes = static function () {
            return ['attachment', 'nonexistent'];
        };
        add_filter('rlic_post_types', $noTypes);
        try {
            $this->index->batch();
            $this->assertSame(0, (int) get_option('rlic_index_running'));
        } finally {
            remove_filter('rlic_post_types', $noTypes);
        }
    }
    public function testApplicationWiringAdminAssetsAndMissingSavedTarget(): void
    {
        global $wp_filter;
        require_once ABSPATH . 'wp-admin/includes/screen.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
        $snapshot = [];
        foreach ($wp_filter as $name => $hook) {
            $snapshot[$name] = clone $hook;
        }
        try {
            delete_option('rlic_schema');
            $this->plugin->boot();
            $this->plugin->register();
            do_action('admin_init');
            do_action('admin_menu');
            $links = apply_filters('plugin_action_links_' . plugin_basename(RLIC_FILE), []);
            $this->assertStringContainsString('Settings', $links[0]);
            do_action('set_object_terms', $this->source);
            set_current_screen('post');
            $this->plugin->metaBoxes();
            $this->plugin->adminAssets('index.php');
            $this->plugin->adminAssets('post.php');
            $this->assertTrue(wp_script_is('rlic-editor', 'enqueued'));
            $this->assertTrue(wp_style_is('rlic-editor', 'enqueued'));
            update_post_meta($this->source, '_rlic_manual', [999999, $this->related]);
            wp_update_post(['ID' => $this->related, 'post_status' => 'private', 'post_title' => 'Confidential private destination']);
            ob_start();
            $this->plugin->editor(get_post($this->source));
            $html = ob_get_clean();
            $this->assertStringContainsString('Unavailable post', $html);
            $this->assertStringNotContainsString('Confidential private destination', $html);
        } finally {
            $wp_filter = $snapshot;
            set_current_screen('front');
        }
    }
    private function goToPost(): void
    {
        global $wp_query, $wp_the_query, $post;
        $wp_query = new WP_Query(['p' => $this->source]);
        $wp_the_query = $wp_query;
        $wp_query->the_post();
        $post = get_post($this->source);
    }
}
