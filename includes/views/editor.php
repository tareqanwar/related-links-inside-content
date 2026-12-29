<?php
/** Editorial controls. Values and public destination summaries are prepared by Plugin. */
namespace RLIC;
defined('ABSPATH') || exit;
wp_nonce_field('rlic_save', 'rlic_nonce');
?>
<div class="rlic-editor" data-post="<?php echo esc_attr($post->ID); ?>" data-default-mode="<?php echo esc_attr($siteSettings['mode']); ?>" data-default-count="<?php echo esc_attr($siteSettings['count']); ?>">
    <div class="rlic-editor__intro">
        <div><p class="rlic-eyebrow"><?php esc_html_e('Connect your content', 'related-links-inside-content'); ?></p><p><?php esc_html_e('Choose links yourself, find matches from your draft, or combine both.', 'related-links-inside-content'); ?></p></div>
        <span class="rlic-badge" id="rlic-mode-summary"><?php echo esc_html($modeSummary); ?></span>
    </div>
    <input type="hidden" name="rlic_manual" id="rlic-manual" value="<?php echo esc_attr(implode(',', $pins)); ?>">
    <input type="hidden" name="rlic_dismissed" id="rlic-dismissed" value="<?php echo esc_attr(implode(',', $dismissed)); ?>">
    <input type="hidden" name="rlic_feedback" id="rlic-feedback" value="<?php echo esc_attr(wp_json_encode($values['feedback'] ?: new \stdClass())); ?>">
    <div class="rlic-editor__columns">
        <section class="rlic-panel rlic-selections" aria-labelledby="rlic-selected-heading">
            <div class="rlic-panel__header"><h3 id="rlic-selected-heading"><?php esc_html_e('Selected links', 'related-links-inside-content'); ?></h3><span class="rlic-count" id="rlic-selected-count"><?php echo esc_html(count($pins) . ' / 12'); ?></span></div>
            <p class="rlic-muted" id="rlic-selection-help"><?php esc_html_e('Manual choices appear first in Hybrid mode. Use the arrows to change their order.', 'related-links-inside-content'); ?></p>
            <ol role="list" id="rlic-pins" aria-label="<?php esc_attr_e('Selected links in display order', 'related-links-inside-content'); ?>">
                <?php foreach ($selected as $rlic_item) : ?>
                <li data-id="<?php echo esc_attr($rlic_item['id']); ?>" data-title="<?php echo esc_attr($rlic_item['title']); ?>" data-url="<?php echo esc_url($rlic_item['url']); ?>"><span><?php echo esc_html($rlic_item['title']); ?></span></li>
                <?php endforeach; ?>
            </ol>
            <div class="rlic-empty" id="rlic-no-pins" <?php echo $pins ? 'hidden' : ''; ?>>
                <span class="dashicons dashicons-admin-links" aria-hidden="true"></span><strong><?php esc_html_e('No manual links selected', 'related-links-inside-content'); ?></strong><p><?php esc_html_e('Search for a post, or use Automatic mode to find relevant content.', 'related-links-inside-content'); ?></p>
            </div>
        </section>
        <section class="rlic-panel rlic-discovery" aria-labelledby="rlic-find-heading">
            <div class="rlic-panel__header"><h3 id="rlic-find-heading"><?php esc_html_e('Find relevant content', 'related-links-inside-content'); ?></h3></div>
            <label class="rlic-field-label" for="rlic-search"><?php esc_html_e('Find a post or page', 'related-links-inside-content'); ?></label>
            <div class="rlic-search"><span class="dashicons dashicons-search" aria-hidden="true"></span><input type="search" id="rlic-search" autocomplete="off" placeholder="<?php esc_attr_e('Search published content…', 'related-links-inside-content'); ?>" aria-describedby="rlic-search-help"></div>
            <p class="rlic-muted" id="rlic-search-help"><?php esc_html_e('Search by title or topic. Only public, eligible destinations appear.', 'related-links-inside-content'); ?></p>
            <div class="rlic-discovery__actions"><button type="button" class="button button-secondary" id="rlic-suggest"><?php esc_html_e('Refresh automatic suggestions', 'related-links-inside-content'); ?></button><span class="spinner" id="rlic-loading" aria-hidden="true"></span></div>
            <label class="rlic-check"><input type="checkbox" id="rlic-live"> <?php esc_html_e('Refresh suggestions as I write', 'related-links-inside-content'); ?></label>
            <p class="rlic-muted rlic-discovery__hint"><?php esc_html_e('Suggestions use your current draft. No publishing needed.', 'related-links-inside-content'); ?></p>
            <p id="rlic-status" class="rlic-feedback" role="status" aria-live="polite"></p>
            <ul role="list" id="rlic-results" aria-label="<?php esc_attr_e('Content results', 'related-links-inside-content'); ?>" aria-busy="false"></ul>
            <button type="button" class="button-link" id="rlic-reset-dismissed"><?php esc_html_e('Reset dismissed suggestions', 'related-links-inside-content'); ?> <span id="rlic-dismissed-count"></span></button>
        </section>
    </div>
    <div class="rlic-editor__footer"><p class="rlic-muted"><span class="dashicons dashicons-saved" aria-hidden="true"></span><?php esc_html_e('Save or update this post to keep link choices and reviews.', 'related-links-inside-content'); ?></p><button type="button" class="button-link" id="rlic-undo" hidden><?php esc_html_e('Undo last action', 'related-links-inside-content'); ?></button></div>
    <details class="rlic-details" id="rlic-post-options" <?php echo $customized ? 'open' : ''; ?>>
        <summary><?php esc_html_e('Post settings', 'related-links-inside-content'); ?><span class="rlic-muted"><?php echo esc_html($customized ? __('Customized', 'related-links-inside-content') : __('Using site defaults', 'related-links-inside-content')); ?></span></summary>
        <p class="rlic-muted"><?php esc_html_e('These defaults apply to automatic placement and shortcodes without explicit options. Each Related Links block keeps its own settings.', 'related-links-inside-content'); ?></p>
        <div class="rlic-fields">
            <div class="rlic-field"><label for="rlic-post-mode"><?php esc_html_e('Mode for this post', 'related-links-inside-content'); ?></label><select name="rlic_mode" id="rlic-post-mode">
            <?php foreach (['' => __('Use site default', 'related-links-inside-content'), 'hybrid' => __('Hybrid', 'related-links-inside-content'), 'manual' => __('Manual', 'related-links-inside-content'), 'automatic' => __('Automatic', 'related-links-inside-content')] as $rlic_value => $rlic_label) : ?>
                <option value="<?php echo esc_attr($rlic_value); ?>" <?php selected($values['mode'], $rlic_value); ?>><?php echo esc_html($rlic_label); ?></option>
            <?php endforeach; ?>
            </select></div>
            <div class="rlic-field"><label for="rlic-post-count"><?php esc_html_e('Link count for this post', 'related-links-inside-content'); ?></label><select name="rlic_count" id="rlic-post-count"><option value="0" <?php selected($values['count'], 0); ?>><?php /* translators: %d: site default number of links. */ echo esc_html(sprintf(__('Use site default (%d)', 'related-links-inside-content'), $siteSettings['count'])); ?></option>
            <?php for ($rlic_count = 1; $rlic_count <= 12; $rlic_count++) : ?><option value="<?php echo esc_attr($rlic_count); ?>" <?php selected($values['count'], $rlic_count); ?>><?php echo esc_html($rlic_count); ?></option><?php endfor; ?>
            </select></div>
            <div class="rlic-field"><label for="rlic-language"><?php esc_html_e('Content language', 'related-links-inside-content'); ?></label><input type="text" maxlength="32" name="rlic_language" id="rlic-language" placeholder="<?php esc_attr_e('Automatic', 'related-links-inside-content'); ?>" value="<?php echo esc_attr($values['language']); ?>" aria-describedby="rlic-language-help"><p class="rlic-muted" id="rlic-language-help"><?php esc_html_e('Leave blank to detect or use your multilingual plugin. To override, use a code such as en, fr or bn.', 'related-links-inside-content'); ?></p></div>
        </div>
        <div class="rlic-post-checks">
        <?php foreach (['_rlic_exclude' => __('Exclude this post from recommendations', 'related-links-inside-content'), '_rlic_disable_auto' => __('Disable automatic placement on this post', 'related-links-inside-content')] as $rlic_key => $rlic_label) : ?>
            <label class="rlic-check"><input type="checkbox" name="<?php echo esc_attr($rlic_key); ?>" value="1" <?php checked($values[$rlic_key], '1'); ?>> <?php echo esc_html($rlic_label); ?></label>
        <?php endforeach; ?>
        </div>
    </details>
    <details class="rlic-details" id="rlic-insert-help"><summary><?php esc_html_e('Place links anywhere', 'related-links-inside-content'); ?></summary><p><?php esc_html_e('Insert a Related Links block, use the Classic Editor insert button, or paste this shortcode into a supported builder widget.', 'related-links-inside-content'); ?></p><div class="rlic-copy"><label class="screen-reader-text" for="rlic-shortcode"><?php esc_html_e('Related Links shortcode', 'related-links-inside-content'); ?></label><input readonly dir="ltr" id="rlic-shortcode" value="[rlic]" spellcheck="false"><button type="button" class="button" id="rlic-copy" hidden><?php esc_html_e('Copy shortcode', 'related-links-inside-content'); ?></button></div><p id="rlic-copy-status" class="rlic-muted" role="status"></p><p class="rlic-muted"><?php esc_html_e('Your original shortcodes still work. The first three manual choices supply their links.', 'related-links-inside-content'); ?></p></details>
</div>
