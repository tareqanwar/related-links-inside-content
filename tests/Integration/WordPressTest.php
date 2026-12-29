<?php

use PHPUnit\Framework\TestCase;
use RLIC\Index;
use RLIC\Plugin;
use RLIC\Ranker;
use RLIC\Recommendations;
use RLIC\Tokenizer;
use RLIC\Queue;
use RLIC\Store;
use RLIC\Worker;

/** Runs exclusively against the explicitly configured disposable WordPress database. */
final class WordPressTest extends TestCase
{
    private $index;
    private $recommendations;
    private $plugin;
    private $queue;
    private $store;
    private $worker;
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
        $this->queue = new Queue($wpdb, 'time');
        $this->store = new Store($wpdb);
        $this->index = new Index($wpdb, new Tokenizer(), $this->queue, $this->store);
        $this->recommendations = new Recommendations($this->index, new Ranker(), $this->store, $this->queue);
        $this->worker = new Worker($this->index, $this->recommendations, $this->queue);
        $this->plugin = new Plugin($this->index, $this->recommendations, $this->queue, $this->worker);
        $this->source = $this->post('Solar panel battery storage', 'Solar panels convert sunlight into electricity. Solar battery storage powers homes overnight.');
        $this->related = $this->post('Solar battery storage installation', 'Solar panels and battery storage improve solar electricity at home.');
        $this->other = $this->post('Chocolate cake baking', 'Butter flour sugar chocolate oven baking dessert.');
        wp_set_current_user(1);
        delete_option('rlic_settings');
        $_POST = [];
        $this->drain();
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
        $this->assertIsArray($this->store->get($this->source));
        $this->assertSame($this->related, $automatic[0]->ID);
        $this->assertNotContains($this->other, wp_list_pluck($automatic, 'ID'));
        wp_update_post(['ID' => $this->related, 'post_content' => 'Chocolate cake.', 'post_title' => 'Baking']);
        $this->drain();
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
        $this->assertSame(['label' => 'Title', 'count' => 12, 'mode' => 'hybrid', 'automatic' => 1, 'placement' => 'end', 'gap' => 3, 'inline_max' => 3], $this->plugin->sanitizeSettings(['label' => '<b>Title</b>', 'count' => 100, 'mode' => 'bad', 'automatic' => '1']));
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
        $this->drain();
        $this->assertContains($this->other, wp_list_pluck($this->recommendations->get($this->source, 'automatic', 12), 'ID'));
        wp_delete_term($term['term_id'], 'category');
        $this->index->remove($this->source);
        $this->assertSame([], $this->index->matches($this->source)['query']);
        update_option('rlic_index_cursor', 0);
        update_option('rlic_index_running', 1);
        $this->drain();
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
        foreach (['[rlic]', '[rlic_related_posts]', '[rlic_related_post_one]', '<!-- wp:rlic/related-posts /-->'] as $explicit) {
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
        $this->assertSame(RLIC_SCHEMA, get_option('rlic_schema'));
        $this->assertNotFalse(wp_next_scheduled('rlic_index_batch'));
        $unique = $this->post('zqxvuniqueword', '');
        $this->drain();
        $this->assertSame([], $this->index->matches($unique)['documents']);
        $this->assertSame('', $this->recommendations->render($unique, 'automatic'));
        $before = $this->index->matches($this->source)['query'];
        $fault = static function ($query) use ($wpdb) {
            return 0 === strpos($query, "INSERT INTO {$wpdb->prefix}rlic_terms") ? 'INSERT INTO intentionally_missing_rlic_table VALUES (1)' : $query;
        };
        $suppressed = $wpdb->suppress_errors(true);
        add_filter('query', $fault);
        try {
            $this->assertFalse($this->index->update($this->source, true));
        } finally {
            remove_filter('query', $fault);
            $wpdb->suppress_errors($suppressed);
        }
        $this->assertSame($before, $this->index->matches($this->source)['query']);
        $this->assertNotFalse(wp_next_scheduled('rlic_index_batch'));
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
            $this->assertTrue(wp_style_is('rlic-admin', 'enqueued'));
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
    public function testDurableResultsSurviveCacheLossAndReaderNeverScores(): void
    {
        global $wpdb;
        $before = wp_list_pluck($this->recommendations->get($this->source, 'automatic'), 'ID');
        delete_transient('rlic_scores_' . $this->source);
        wp_cache_flush();
        $this->assertSame($before, wp_list_pluck($this->recommendations->get($this->source, 'automatic'), 'ID'));
        $this->store->remove($this->source);
        update_post_meta($this->source, '_rlic_manual', [$this->other]);
        $queries = [];
        $observe = static function ($sql) use (&$queries) {
            $queries[] = $sql;
            return $sql;
        };
        add_filter('query', $observe);
        try {
            $posts = $this->recommendations->get($this->source);
        } finally {
            remove_filter('query', $observe);
        }
        $this->assertSame([$this->other], wp_list_pluck($posts, 'ID'));
        foreach ($queries as $sql) {
            $this->assertStringNotContainsString($wpdb->prefix . 'rlic_terms', $sql);
            $this->assertStringNotContainsString($wpdb->prefix . 'rlic_vocabulary', $sql);
            $this->assertStringNotContainsString($wpdb->prefix . 'rlic_corpus', $sql);
        }
        $this->assertGreaterThan(0, $this->queue->status()['pending']);
        $this->drain();
        $this->assertSame([$this->other, $this->related], wp_list_pluck($this->recommendations->get($this->source), 'ID'));
    }

    public function testFinalistsAreBatchLoadedAndVisibilityStillWins(): void
    {
        global $wpdb;
        $scores = [];
        for ($i = 0; $i < 30; $i++) {
            $scores[$this->post('Batch candidate ' . $i)] = 100 - $i;
        }
        $document = $this->index->document($this->source);
        $this->assertTrue($this->store->put($this->source, $document['content_hash'], $scores, (int) $this->index->statistics()['revision']));
        wp_cache_flush();
        $start = $wpdb->num_queries;
        $posts = $this->recommendations->get($this->source, 'automatic', 3);
        $this->assertCount(3, $posts);
        $this->assertLessThanOrEqual(18, $wpdb->num_queries - $start, 'Reader query count must not scale with all scored candidates.');
        $ids = array_keys($scores);
        wp_update_post(['ID' => $ids[0], 'post_status' => 'private']);
        update_post_meta($ids[1], '_rlic_exclude', '1');
        $this->assertSame(array_slice($ids, 2, 3), wp_list_pluck($this->recommendations->get($this->source, 'automatic', 3), 'ID'));
    }

    public function testUnchangedSavesAndRevisionsDoNotFlushRecommendations(): void
    {
        $before = $this->store->get($this->source);
        $this->index->request($this->source);
        wp_update_post(['ID' => $this->source, 'post_title' => get_the_title($this->source)]);
        $revision = wp_insert_post(['post_title' => 'Background revision', 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $this->source]);
        $this->ids[] = $revision;
        $result = $this->worker->run(100, 10);
        $this->assertSame(0, array_sum($result));
        $this->assertSame($before, $this->store->get($this->source));
    }

    public function testCorpusStatisticsAndStoredResultsHaveVersionFences(): void
    {
        global $wpdb;
        $before = $this->index->statistics();
        $document = $this->index->document($this->source);
        wp_update_post(['ID' => $this->related, 'post_content' => 'Solar battery solar battery updated electricity guide.']);
        $this->assertTrue($this->index->update($this->related));
        $this->assertFalse($this->store->put($this->source, $document['content_hash'], [$this->other => 100], (int) $before['revision']));
        $this->drain();
        $stats = $this->index->statistics();
        $actual = $wpdb->get_row("SELECT COUNT(*) AS count,SUM(length) AS total_length FROM {$wpdb->prefix}rlic_documents WHERE content_hash<>''", ARRAY_A);
        $this->assertSame((int) $actual['count'], (int) $stats['count']);
        $this->assertSame((int) $actual['total_length'], (int) $stats['total_length']);
        $actualDf = $wpdb->get_results("SELECT t.term,COUNT(*) AS documents FROM {$wpdb->prefix}rlic_terms t JOIN {$wpdb->prefix}rlic_documents d ON d.post_id=t.post_id WHERE d.content_hash<>'' GROUP BY term ORDER BY term", ARRAY_A);
        $this->assertSame($actualDf, $wpdb->get_results("SELECT term,documents FROM {$wpdb->prefix}rlic_vocabulary ORDER BY term", ARRAY_A));
    }

    public function testJobsCoalescePreserveNewerRequestsAndRecoverLeases(): void
    {
        global $wpdb;
        $now = time();
        $queue = new Queue($wpdb, static function () use (&$now) {
            return $now;
        });
        $queue->enqueue($this->source, 'refresh');
        $queue->enqueue($this->source, 'refresh');
        $result = $queue->process(function () use ($queue) {
            $queue->enqueue($this->source, 'refresh');
            return true;
        }, 1);
        $this->assertSame(1, $result['superseded']);
        $this->assertSame(1, $queue->status()['pending']);
        $this->assertSame(1, $queue->process(static function () {
            return true;
        }, 1)['completed']);
        $queue->enqueue($this->source, 'refresh');
        $wpdb->update($wpdb->prefix . 'rlic_jobs', ['status' => 'running', 'owner' => 'abandoned', 'locked_until' => $now + 120], ['post_id' => $this->source, 'kind' => 'refresh']);
        $this->assertSame(0, array_sum($queue->process(static function () {
            return true;
        }, 1)));
        $now += 121;
        $this->assertSame(1, $queue->process(static function () {
            return true;
        }, 1)['completed']);
    }

    public function testRetriesAreBoundedAndErrorDetailsAreSafe(): void
    {
        global $wpdb;
        $now = time();
        $queue = new Queue($wpdb, static function () use (&$now) {
            return $now;
        });
        $queue->enqueue($this->source, 'refresh');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $result = $queue->process(static function () {
                throw new RuntimeException('private-provider-detail-must-not-be-stored');
            }, 1);
            $this->assertSame(1, $result['failed']);
            $now += 1000;
        }
        $this->assertSame(1, $queue->status()['failed']);
        $this->assertStringNotContainsString('private-provider-detail', wp_json_encode($queue->status()));
        $this->assertSame(1, $queue->retry());
        $this->assertSame(1, $queue->process(static function () {
            return true;
        }, 1)['completed']);
        wp_set_current_user(0);
        do_action('rest_api_init');
        $this->assertSame(401, rest_do_request(new WP_REST_Request('GET', '/rlic/v1/status'))->get_status());
        wp_set_current_user(1);
        $this->assertSame(200, rest_do_request(new WP_REST_Request('GET', '/rlic/v1/status'))->get_status());
    }

    public function testRebuildRepairsAggregatesAndCommitFailureIsNotAcknowledged(): void
    {
        global $wpdb;
        $wpdb->query("UPDATE {$wpdb->prefix}rlic_corpus SET documents=documents+20,total_length=total_length+100");
        $wpdb->query("UPDATE {$wpdb->prefix}rlic_vocabulary SET documents=documents+20");
        Index::rebuild();
        $this->drain();
        $stats = $this->index->statistics();
        $this->assertSame((int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}rlic_documents WHERE content_hash<>''"), (int) $stats['count']);
        $this->assertSame(0, (int) get_option('rlic_rebuild_reconcile'));
        $before = $this->store->get($this->source);
        $fault = static function ($sql) {
            return 'COMMIT' === $sql ? 'INTENTIONALLY INVALID COMMIT' : $sql;
        };
        $suppressed = $wpdb->suppress_errors(true);
        add_filter('query', $fault);
        try {
            $this->assertFalse($this->store->put($this->source, $this->index->document($this->source)['content_hash'], [$this->other => 999], (int) $stats['revision']));
        } finally {
            remove_filter('query', $fault);
            $wpdb->suppress_errors($suppressed);
        }
        $this->assertSame($before, $this->store->get($this->source));
    }

    public function testLanguageIsolationAndCurrentOverrides(): void
    {
        $foreign = $this->post('Solar battery storage installation', 'Solar panels and battery storage electricity.', ['meta_input' => ['_rlic_language' => 'fr']]);
        $this->drain();
        $this->assertNotContains($foreign, wp_list_pluck($this->recommendations->get($this->source, 'automatic', 12), 'ID'));
        update_post_meta($this->related, '_rlic_language', 'fr');
        // Current explicit language authority beats an older stored result before the worker runs.
        $this->assertNotContains($this->related, wp_list_pluck($this->recommendations->get($this->source, 'automatic', 12), 'ID'));
        update_post_meta($this->source, '_rlic_manual', [$foreign]);
        $this->assertSame($foreign, $this->recommendations->get($this->source, 'manual')[0]->ID);
    }

    public function testInformativeTitlesAndFormerlyEmptySourcesRefresh(): void
    {
        $words = implode(' ', array_map(static function ($id) { return 'boilerplate' . $id; }, range(1, 100)));
        $source = $this->post('Woodland irrigation planning', str_repeat($words . ' ', 10));
        $target = $this->post('Planning woodland irrigation', 'Water management for woodland irrigation and trees.');
        $this->drain();
        $this->assertSame($target, $this->recommendations->get($source, 'automatic')[0]->ID);
        $single = $this->post('Quasartelescope', '');
        $this->drain();
        $this->assertSame([], $this->recommendations->get($single, 'automatic'));
        $new = $this->post('Quasartelescope observatory', 'Quasartelescope observation equipment.');
        $this->drain();
        $this->assertSame($new, $this->recommendations->get($single, 'automatic')[0]->ID);
    }

    public function testPrivacyChangeDuringTokenizationIsRejectedAcrossConnections(): void
    {
        global $wpdb;
        $other = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $changed = false;
        $id = $this->source;
        $interleave = static function ($sql) use ($wpdb, $other, $id, &$changed) {
            if (!$changed && strpos($sql, "SELECT * FROM {$wpdb->posts} WHERE ID=$id FOR UPDATE") === 0) {
                $changed = true;
                $other->update($wpdb->posts, ['post_status' => 'private'], ['ID' => $id]);
            }
            return $sql;
        };
        add_filter('query', $interleave);
        try { $this->assertFalse($this->index->update($id, true)); }
        finally { remove_filter('query', $interleave); $other->close(); clean_post_cache($id); }
        $this->assertTrue($changed);
        $this->assertSame('private', get_post_status($id));
        $this->assertSame([], $this->recommendations->get($id));
    }

    public function testUnsavedPreviewPermissionsBoundsAndNoPersistence(): void
    {
        do_action('rest_api_init');
        $draft = $this->post('Unrelated unpublished working draft', '', ['post_status' => 'draft']);
        $request = new WP_REST_Request('POST', '/rlic/v1/preview/' . $draft);
        $request->set_param('title', 'Solar battery storage');
        $request->set_param('content', 'Solar panels convert sunlight into electricity and battery storage powers a home.');
        $request->set_param('language', 'en');
        $request->set_param('dismissed', []);
        wp_set_current_user(0);
        $this->assertSame(401, rest_do_request($request)->get_status());
        $subscriber = wp_create_user('rlic_subscriber_' . $draft, wp_generate_password());
        wp_set_current_user($subscriber);
        $this->assertSame(403, rest_do_request($request)->get_status());
        wp_set_current_user(1);
        require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user($subscriber);
        $response = rest_do_request($request);
        $this->assertSame(200, $response->get_status());
        $this->assertContains($this->related, array_column($response->get_data(), 'id'));
        $this->assertNotEmpty($response->get_data()[0]['reason']['terms']);
        $this->assertNull($this->index->document($draft));
        $this->assertNull($this->store->get($draft));
        $this->assertSame('', get_post_field('post_content', $draft));
        $request->set_param('dismissed', [$this->source, $this->related]);
        $this->assertSame([], rest_do_request($request)->get_data());
        $request->set_param('content', str_repeat('x', 65537));
        $this->assertSame(400, rest_do_request($request)->get_status());
        $request->set_param('content', 'Solar panels battery storage sunlight electricity.');
        $request->set_body(str_repeat(' ', 262145));
        $this->assertSame(413, $this->plugin->preview($request)->get_error_data()['status']);
        $request->set_body(''); $request->set_param('dismissed', []);
        wp_update_post(['ID' => $this->related, 'post_status' => 'private']);
        $this->assertNotContains($this->related, array_column(rest_do_request($request)->get_data(), 'id'));
    }

    public function testEditorialOverridesDismissalsAliasesAndFeedback(): void
    {
        $_POST = ['rlic_nonce' => wp_create_nonce('rlic_save'), 'rlic_manual' => (string) $this->related,
            'rlic_dismissed' => "$this->related,$this->related,$this->source", 'rlic_feedback' => wp_slash(wp_json_encode([$this->related => 3, $this->other => 0, 555 => 9])),
            'rlic_mode' => 'manual', 'rlic_count' => '1', 'rlic_language' => 'en_US'];
        $this->plugin->save($this->source);
        $this->assertSame([$this->related], $this->recommendations->dismissed($this->source));
        $this->assertSame([$this->related => 3, $this->other => 0], get_post_meta($this->source, '_rlic_feedback', true));
        $this->assertSame('manual', Plugin::effective($this->source)['mode']);
        $this->assertSame(1, Plugin::effective($this->source)['count']);
        $this->assertSame('en', get_post_meta($this->source, '_rlic_language', true));
        $this->assertSame([], $this->recommendations->get($this->source, 'automatic'));
        $preview = $this->recommendations->draft($this->source, 'Solar battery storage', 'Solar panels battery storage electricity sunlight installation.', 'en', []);
        $this->assertContains($this->related, wp_list_pluck($preview['posts'], 'ID'), 'Resetting the unsaved dismissal list must restore preview results before saving.');
        $this->assertSame([$this->related], wp_list_pluck($this->recommendations->get($this->source, 'hybrid'), 'ID'));
        $this->assertStringContainsString('Solar battery', do_shortcode('[rlic post_id="' . $this->source . '"]'));
        $this->assertSame('', do_shortcode('[rlic post_id="99999999"]'));
        $this->assertTrue(shortcode_exists('rlic_related_posts'));
        $_POST['rlic_manual'] = str_repeat('1,', 3000);
        $this->plugin->save($this->source);
        $this->assertSame([$this->related], $this->recommendations->manual($this->source), 'Oversized editorial submissions must preserve the saved choices.');
    }

    public function testParagraphContextPlacementSpacingDedupAndPrivacy(): void
    {
        $cake = $this->other;
        $p1 = '<p>Solar panels convert sunlight into electricity and power a home during the day.</p>';
        $p2 = '<p>Solar battery storage installation helps solar panels provide electricity overnight.</p>';
        $p3 = '<p>Chocolate cake dessert needs flour sugar butter and gentle oven baking.</p>';
        $p4 = '<p>Chocolate cake baking in an oven develops a rich dessert with butter flour sugar.</p>';
        $html = $p1 . $p2 . '<ul><li><p>This nested paragraph must keep its original markup.</p></li></ul>' . $p3 . $p4;
        wp_update_post(['ID' => $this->source, 'post_content' => $html]);
        update_option('rlic_settings', ['automatic' => 1, 'mode' => 'automatic', 'count' => 2, 'placement' => 'inline', 'gap' => 2, 'inline_max' => 2, 'label' => 'Continue']);
        $this->drain(); $this->goToPost();
        $before = $this->index->statistics()['revision'];
        $rendered = $this->plugin->append($html);
        $this->assertSame(2, substr_count($rendered, 'rlic-inline'));
        $this->assertStringContainsString($p2 . '<p class="rlic_tareqanwar_link rlic-inline">Continue: <a href="' . esc_url(get_permalink($this->related)), $rendered);
        $this->assertStringContainsString($p4 . '<p class="rlic_tareqanwar_link rlic-inline">Continue: <a href="' . esc_url(get_permalink($cake)), $rendered);
        $this->assertSame($html, preg_replace('~<p class="rlic_tareqanwar_link rlic-inline">.*?</p>~s', '', $rendered));
        $this->assertSame($before, $this->index->statistics()['revision']);
        $snapshot = $this->store->get($this->source);
        $stale = $snapshot['contexts']; $stale['layout'] = [3, 2];
        $this->assertTrue($this->store->put($this->source, $snapshot['source_hash'], $snapshot['scores'], (int) $this->index->statistics()['revision'], $snapshot['details'], $stale));
        $this->assertStringContainsString('rlic-related', $this->plugin->append($html), 'A stale layout serves the durable fallback and queues recovery.');
        $this->assertTrue($this->queue->hasReady());
        $this->drain();
        $this->assertSame(2, substr_count($this->plugin->append($html), 'rlic-inline'), 'A subsequent reader request sees the completed context refresh.');
        $this->assertSame(1, substr_count($this->plugin->append('<a href="' . get_permalink($this->related) . '">Already linked</a>' . $html), 'rlic-inline'));
        wp_update_post(['ID' => $cake, 'post_status' => 'private']);
        $this->assertStringNotContainsString('href="' . esc_url(get_permalink($cake)) . '"', $this->plugin->append($html));
        update_post_meta($this->source, '_rlic_manual', [$this->related]);
        update_post_meta($this->source, '_rlic_mode', 'manual');
        $this->assertSame(1, substr_count($this->plugin->append($html), 'rlic-inline'));
        wp_update_post(['ID' => $this->source, 'post_content' => $p1 . $p2]);
        $this->goToPost();
        $this->assertStringContainsString('rlic-related', $this->plugin->append($p1 . $p2));
    }

    public function testOverdueWorkHealthWithoutFalseAlarmForScheduledWork(): void
    {
        $this->queue->enqueue($this->source, 'refresh');
        wp_clear_scheduled_hook('rlic_index_batch');
        $heartbeat = get_option('rlic_worker_heartbeat');
        update_option('rlic_worker_heartbeat', time() - 600, false);
        $this->assertTrue($this->queue->status()['stalled']);
        wp_schedule_single_event(time() + 10, 'rlic_index_batch');
        $this->assertFalse($this->queue->status()['stalled']);
        wp_clear_scheduled_hook('rlic_index_batch');
        update_option('rlic_worker_heartbeat', time(), false);
        $this->assertFalse($this->queue->status()['stalled']);
        $this->assertGreaterThan(0, $this->plugin->health()['last_run']);
        update_option('rlic_worker_heartbeat', $heartbeat, false);
        $this->queue->schedule();
    }

    public function testRegisteredWordPressCronHookAdvancesDurableJobs(): void
    {
        $this->assertNotNull($this->index->document($this->related));
        wp_update_post(['ID' => $this->related, 'post_status' => 'private']);
        $this->assertTrue($this->queue->hasReady());
        $started = time();
        do_action_ref_array('rlic_index_batch', []);
        $this->assertNull($this->index->document($this->related));
        $this->assertGreaterThanOrEqual($started, (int) get_option('rlic_worker_heartbeat'));
        $this->assertNotContains($this->related, wp_list_pluck($this->recommendations->get($this->source, 'automatic'), 'ID'));
        wp_update_post(['ID' => $this->related, 'post_status' => 'publish']);
        do_action('rlic_index_batch');
        $this->assertNotNull($this->index->document($this->related));
    }

    public function testEditorialAndSettingsViewsEscapeStoredValuesAndHideUnavailableTargets(): void
    {
        wp_update_post(['ID' => $this->related, 'post_title' => '<b>Solar & storage</b>']);
        wp_update_post(['ID' => $this->other, 'post_title' => 'Unavailable private destination', 'post_status' => 'private']);
        update_post_meta($this->source, '_rlic_manual', [$this->related, $this->other]);
        update_post_meta($this->source, '_rlic_mode', 'manual');
        update_post_meta($this->source, '_rlic_count', 2);
        update_post_meta($this->source, '_rlic_language', 'fr');
        ob_start(); $this->plugin->editor(get_post($this->source)); $html = ob_get_clean();
        $this->assertStringContainsString('Solar &amp; storage', $html);
        $this->assertStringNotContainsString('&lt;b&gt;Solar', $html, 'Editor summaries use the same plain title contract as search.');
        $this->assertStringNotContainsString('Unavailable private destination', $html);
        $this->assertStringNotContainsString(esc_url(get_permalink($this->other)), $html);
        $this->assertStringContainsString('Unavailable post', $html);
        $previous = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument(); $dom->loadHTML('<?xml encoding="UTF-8">' . $html); $xpath = new DOMXPath($dom);
            $this->assertSame('2', $xpath->query('//select[@name="rlic_count"]/option[@selected]')->item(0)->getAttribute('value'));
            $this->assertSame('manual', $xpath->query('//select[@name="rlic_mode"]/option[@selected]')->item(0)->getAttribute('value'));
            $this->assertSame('fr', $xpath->query('//input[@name="rlic_language"]')->item(0)->getAttribute('value'));
            $this->assertTrue($xpath->query('//details[@id="rlic-post-options"]')->item(0)->hasAttribute('open'));
            $this->assertNotNull($xpath->query('//input[@name="rlic_nonce"]')->item(0));
        } finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
        update_option('rlic_settings', ['label' => '<script>view_test</script>', 'automatic' => 0, 'placement' => 'inline', 'gap' => 4, 'inline_max' => 2]);
        ob_start(); $this->plugin->settingsPage(); $settings = ob_get_clean();
        $this->assertStringContainsString('&lt;script&gt;view_test&lt;/script&gt;', $settings);
        $this->assertStringNotContainsString('<script>view_test</script>', $settings);
        $this->assertStringContainsString('name="rlic_settings[gap]" value="4"', $settings);
        $this->assertStringContainsString('name="rlic_settings[inline_max]" value="2"', $settings);
    }

    private function drain(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $result = $this->worker->run(500, 30);
            if (!array_sum($result) && !get_option('rlic_index_running') && !$this->queue->hasReady()) {
                break;
            }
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
