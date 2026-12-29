<?php

/**
 * Plugin Name: Related Links Inside Content
 * Plugin URI: https://wordpress.org/plugins/related-links-inside-content/
 * Description: Related posts and inline internal links with local content matching, manual curation, Gutenberg, Classic Editor and shortcodes.
 * Version: 2.3.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Tareq Anwar
 * Author URI: https://github.com/tareqanwar
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: related-links-inside-content
 */

defined('ABSPATH') || exit;
define('RLIC_VERSION', '2.3.0');
define('RLIC_FILE', __FILE__);
define('RLIC_SCHEMA', '4');
foreach (['Paragraphs', 'Language', 'Tokenizer', 'Ranker', 'Queue', 'Store', 'Index', 'Recommendations', 'Worker', 'Evaluator', 'Commands', 'Plugin'] as $rlic_class) {
    require_once __DIR__ . '/includes/' . $rlic_class . '.php';
}
add_action('plugins_loaded', static function () {
    global $wpdb;
    $tokenizer = new \RLIC\Tokenizer((array) apply_filters('rlic_stopwords', []));
    $queue = new \RLIC\Queue($wpdb, 'time');
    $store = new \RLIC\Store($wpdb);
    $index = new \RLIC\Index($wpdb, $tokenizer, $queue, $store);
    $recommendations = new \RLIC\Recommendations($index, new \RLIC\Ranker(), $store, $queue);
    $worker = new \RLIC\Worker($index, $recommendations, $queue);
    (new \RLIC\Plugin($index, $recommendations, $queue, $worker))->boot();
    if (defined('WP_CLI') && WP_CLI) {
        \WP_CLI::add_command('rlic', new \RLIC\Commands($index, $queue, $worker, $recommendations));
    }
});
register_activation_hook(__FILE__, ['RLIC\\Index', 'install']);
register_deactivation_hook(__FILE__, static function () {
    wp_clear_scheduled_hook('rlic_index_batch');
});
