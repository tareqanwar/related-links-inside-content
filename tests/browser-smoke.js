async (page) => {
    const fixture = __FIXTURE__;
    const base = 'http://127.0.0.1:18892';
    async function openPanel() {
        await page.getByRole('button', {name:/^(Save|Update)$/}).waitFor();
        const toggle = page.getByRole('button', {name:'Meta Boxes', exact:true});
        if (await toggle.count()) {
            await toggle.waitFor();
            if (await toggle.getAttribute('aria-expanded') !== 'true') { await toggle.press('Enter'); }
        }
        await page.locator('#rlic-search').waitFor();
    }
    async function savePost() {
        await page.waitForFunction(() => !window.wp.data.select('core/editor').isSavingPost());
        const saved = page.waitForResponse(response => {
            const url = decodeURIComponent(response.url());
            return response.request().method() === 'POST' && url.includes('/wp/v2/posts/' + fixture.source) && !url.includes('/autosaves') && !url.includes('/revisions');
        });
        await page.getByRole('button', {name:/^(Save|Update)$/}).click();
        const response = await saved;
        assert(response.ok(), 'WordPress rejected the post update: ' + response.status());
        await page.waitForFunction(() => !window.wp.data.select('core/editor').isSavingPost());
    }
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    function assert(value, message) { if (!value) { throw new Error(message); } }
    try {
    await page.goto(base + '/wp-admin/options-general.php?page=rlic-settings');
    if (page.url().includes('wp-login.php')) {
        await page.getByRole('textbox', { name: 'Username or Email Address' }).fill('rlic_admin');
        await page.getByRole('textbox', { name: 'Password', exact: true }).fill('rlic-local-browser-only');
        await page.getByRole('button', { name: 'Log In', exact: true }).click();
    }
    await page.getByLabel('Heading', { exact: true }).fill('Read next');
    await page.getByLabel('Number of links', { exact: true }).fill('3');
    await page.getByLabel('Default mode', { exact: true }).selectOption('hybrid');
    await page.getByRole('checkbox', { name: 'Append related links to posts and pages' }).check();
    await page.getByRole('button', { name: 'Save Changes', exact: true }).click();
    await page.getByText('Settings saved.', { exact: true }).waitFor();
    await page.reload();
    assert(await page.getByLabel('Heading', { exact: true }).inputValue() === 'Read next', 'Heading did not persist');
    await page.locator('#rlic-health').getByText(/Indexed:/).waitFor();
    await page.getByRole('button', {name:'Retry failed tasks',exact:true}).click();
    await page.locator('#rlic-health').getByText(/Indexed:/).waitFor();
    await page.getByRole('button', {name:'Rebuild content index',exact:true}).click();
    await page.waitForURL(/rebuilding=1/);
    await page.locator('#rlic-health').getByText(/Indexed:/).waitFor();
    await page.screenshot({path: 'output/playwright/settings-desktop.png', fullPage: true});

    await page.goto(base + '/wp-admin/post.php?post=' + fixture.source + '&action=edit');
    const welcome = page.getByRole('dialog', {name: 'Welcome to the editor'});
    const saveButton = page.getByRole('button', {name:/^(Save|Update)$/});
    // The welcome guide mounts asynchronously on a fresh WordPress account.
    await Promise.race([saveButton.waitFor(), welcome.getByRole('button', {name:'Close',exact:true}).waitFor()]);
    if (await welcome.isVisible()) { await welcome.getByRole('button', {name:'Close', exact:true}).click(); }
    await saveButton.waitFor();
    const panel = page.locator('.rlic-editor');
    await openPanel();
    await panel.getByRole('searchbox', {name:'Find a post or page'}).fill('sustainable');
    await panel.locator('#rlic-results').getByRole('button', {name:'Editor selection: sustainable home design', exact:true}).click();
    await panel.getByRole('button', {name:'Refresh automatic suggestions', exact:true}).click();
    const suggestion = panel.locator('#rlic-results').getByRole('button', {name:'Solar battery installation checklist', exact:true});
    await suggestion.waitFor();
    assert(!await panel.locator('#rlic-results').getByRole('button', {name:'Editor selection: sustainable home design', exact:true}).count(), 'Incidental single-word match leaked into automatic results');
    await suggestion.click();
    await panel.locator('#rlic-pins li').nth(1).getByRole('button', {name:'Move up', exact:true}).click();
    assert(await panel.locator('#rlic-manual').inputValue() === fixture.related + ',' + fixture.manual, 'Manual ordering failed');
    assert(await panel.locator('#rlic-pins li').first().getByRole('button', {name:'Remove',exact:true}).evaluate(el => el === document.activeElement), 'Keyboard focus was lost after reordering');
    await savePost();
    await page.reload();
    await openPanel();
    await panel.locator('#rlic-pins li').nth(1).waitFor();
    assert(await panel.locator('#rlic-manual').inputValue() === fixture.related + ',' + fixture.manual, 'Selections did not survive reload');
    await page.screenshot({path:'output/playwright/editor-desktop.png', fullPage:true});
    await panel.locator('#rlic-pins li').nth(0).getByRole('button', {name:'Remove', exact:true}).click();
    await panel.locator('#rlic-pins li').nth(0).getByRole('button', {name:'Remove', exact:true}).click();
    await savePost();
    await page.reload();
    await openPanel();
    assert(await panel.locator('#rlic-manual').inputValue() === '', 'Clearing selections did not persist');

    await page.goto(base + '/?p=' + fixture.source);
    const related = page.locator('.rlic-related');
    await related.getByRole('link', {name:'Solar battery installation checklist', exact:true}).waitFor();
    assert(await related.count() === 1, 'Automatic placement duplicated');
    assert(await related.getByRole('heading', {name:'Read next'}).count() === 1, 'Saved heading not rendered');
    assert(!await related.getByRole('link', {name:'Editor selection: sustainable home design', exact:true}).count(), 'Unrelated result rendered');
    await page.screenshot({path:'output/playwright/frontend-desktop.png', fullPage:true});
    await page.setViewportSize({width:390,height:844});
    await page.screenshot({path:'output/playwright/frontend-mobile.png', fullPage:true});
    assert(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'Mobile page overflows');
    await related.getByRole('link').first().focus();
    await related.getByRole('link').first().press('Tab');
    await page.keyboard.press('Shift+Tab');
    assert(await related.getByRole('link').first().evaluate(el => getComputedStyle(el).outlineStyle !== 'none'), 'Keyboard focus has no visible outline');
    await page.setViewportSize({width:1280,height:900});
    await page.goto(base + '/wp-admin/post.php?post=' + fixture.source + '&action=edit');
    await page.getByRole('button', {name:'Block Inserter', exact:true}).click();
    await page.getByRole('searchbox', {name:'Search', exact:true}).fill('Related Links');
    await page.getByRole('option', {name:/Related Links/}).click();
    await page.getByRole('combobox', {name:'Mode', exact:true}).selectOption('automatic');
    await page.getByRole('textbox', {name:'Heading (blank uses settings)', exact:true}).fill('Explore next');
    await savePost();
    await page.screenshot({path:'output/playwright/block-editor.png', fullPage:true});
    await page.goto(base + '/?p=' + fixture.source);
    await page.locator('.rlic-related').getByRole('heading', {name:'Explore next', exact:true}).waitFor();
    assert(await page.locator('.rlic-related').count() === 1, 'Explicit block duplicated automatic placement');
    await page.locator('.rlic-related').getByRole('link', {name:'Solar battery installation checklist', exact:true}).waitFor();
    // The actual Classic Editor plugin exercises both Text and TinyMCE insertion paths.
    await page.goto(base + '/wp-admin/post.php?post=' + fixture.source + '&action=edit&classic-editor&classic-editor__forget');
    await page.locator('#content-html').click();
    await page.locator('#title').fill('Sustainable architecture insulation ventilation windows');
    await page.locator('#content').fill('<p>Insulation ventilation windows sustainable architecture for a comfortable house.</p>');
    await page.locator('#rlic-suggest').click();
    await page.locator('#rlic-results').getByRole('button', {name:'Editor selection: sustainable home design', exact:true}).waitFor();
    assert(await page.locator('#rlic-results .rlic-reason').count() > 0, 'Draft suggestions have no explanation');
    assert(!await page.locator('#rlic-results').getByRole('button', {name:'Solar battery installation checklist', exact:true}).count(), 'Unsaved body was ignored');
    await page.screenshot({path:'output/playwright/classic-unsaved-preview.png',fullPage:true});
    const paragraphs = '<p>Solar panels convert sunlight into electricity for the household during the day.</p>\n<p>Solar battery storage installation powers homes with solar electricity overnight.</p>\n<p>Solar panels need safe installation and reliable sunlight to generate electricity.</p>\n<p>Battery storage installation preserves solar electricity for later home use.</p>';
    await page.locator('#title').fill('Solar panel battery storage guide');
    await page.locator('#content').fill(paragraphs);
    await page.locator('#rlic-language').fill('en');
    await page.locator('#rlic-post-mode').selectOption('automatic');
    await page.locator('#rlic-post-count').fill('1');
    await page.locator('#rlic-suggest').click();
    const draftRow = page.locator('#rlic-results li').filter({has:page.getByRole('button', {name:'Solar battery installation checklist',exact:true})});
    await draftRow.getByRole('button', {name:'Useful',exact:true}).click();
    await draftRow.getByRole('button', {name:'Dismiss',exact:true}).click();
    await page.locator('#publish').click();
    await page.locator('#message').getByText(/Post updated/).waitFor();
    await page.reload();
    assert(await page.locator('#rlic-dismissed').inputValue() === String(fixture.related), 'Dismissal did not survive save/reload');
    assert(await page.locator('#rlic-post-mode').inputValue() === 'automatic' && await page.locator('#rlic-post-count').inputValue() === '1' && await page.locator('#rlic-language').inputValue() === 'en', 'Post overrides did not persist');
    await page.locator('#rlic-suggest').click();
    await page.locator('#rlic-status').getByText('No matching public posts found.', {exact:true}).waitFor();
    await page.locator('#rlic-reset-dismissed').click();
    await page.locator('#rlic-results li').first().getByRole('button', {name:'Useful',exact:true}).click();
    await page.locator('#content-html').click();
    await page.locator('#content').evaluate(el => { el.focus(); el.setSelectionRange(el.value.length, el.value.length); });
    await page.getByRole('button', {name:'Insert Related Links',exact:true}).click();
    assert((await page.locator('#content').inputValue()).includes('[rlic]'), 'Classic Text insertion failed');
    await page.locator('#content-tmce').click();
    await page.waitForFunction(() => window.tinymce && window.tinymce.get('content') && window.tinymce.get('content').initialized && !window.tinymce.get('content').isHidden());
    await page.frameLocator('#content_ifr').locator('body').click();
    await page.frameLocator('#content_ifr').locator('body').press('ControlOrMeta+End');
    await page.getByRole('button', {name:'Insert Related Links',exact:true}).click();
    assert(await page.evaluate(() => (window.tinymce.get('content').getContent().match(/\[rlic\]/g) || []).length) === 2, 'Classic Visual insertion failed');
    await page.locator('#publish').click();
    await page.locator('#message').getByText(/Post updated/).waitFor();
    await page.goto(base + '/?p=' + fixture.source);
    assert(await page.locator('.rlic-related').count() === 2, 'Shortcode aliases failed or automatic placement duplicated them');
    const denied = await page.request.post(base + '/?rest_route=/rlic/v1/preview/' + fixture.source, {data:{title:'Solar',content:'Solar battery'}});
    assert(denied.status() === 401, 'Cookie request without REST nonce was accepted');
    await page.goto(base + '/wp-admin/post.php?post=' + fixture.source + '&action=edit&classic-editor&classic-editor__forget');
    await page.locator('#content-html').click();
    await page.locator('#content').fill(paragraphs);
    await page.locator('#publish').click();
    await page.locator('#message').getByText(/Post updated/).waitFor();
    await page.goto(base + '/wp-admin/options-general.php?page=rlic-settings');
    await page.getByLabel('Placement', {exact:true}).selectOption('inline');
    await page.getByLabel('Paragraph spacing', {exact:true}).fill('2');
    await page.getByLabel('Maximum inline links', {exact:true}).fill('2');
    await page.getByRole('button', {name:'Save Changes',exact:true}).click();
    await page.getByText('Settings saved.', {exact:true}).waitFor();
    const restNonce = await page.evaluate(() => window.wp.apiFetch.nonceMiddleware.nonce);
    const placementDeadline = Date.now() + 37500; // Existing 7.5s worker polling +30s DOM deadline, now observing fresh responses.
    let placementState = {};
    do {
        await page.request.get(base + '/wp-cron.php');
        await page.goto(base + '/?p=' + fixture.source);
        if (await page.locator('.rlic-inline').count()) { break; }
        const statusResponse = await page.request.get(base + '/?rest_route=/rlic/v1/status', {headers:{'X-WP-Nonce':restNonce}});
        assert(statusResponse.ok(), 'Could not inspect background placement state');
        placementState = await statusResponse.json();
        assert(placementState.failed === 0, 'Background placement failed: ' + JSON.stringify(placementState));
        await page.waitForTimeout(250);
    } while (Date.now() < placementDeadline);
    const inline = page.locator('.rlic-inline');
    assert(await inline.getByRole('link', {name:'Solar battery installation checklist',exact:true}).count() === 1, 'Inline placement not ready within37.5s: ' + JSON.stringify(placementState));
    assert(await inline.count() === 1, 'Inline count or destination deduplication failed');
    assert(await inline.evaluate(el => el.previousElementSibling.textContent.includes('Solar battery storage installation')), 'Paragraph spacing was ignored');
    assert(await page.locator('.rlic-related').count() === 0, 'Inline placement also appended an end list');
    await page.setViewportSize({width:390,height:844});
    assert(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'Inline mobile layout overflows');
    await page.screenshot({path:'output/playwright/inline-mobile.png',fullPage:true});
    assert(errors.length === 0, 'JavaScript errors: ' + errors.join('; '));
    return {passed:true, flows:['settings persistence','index health/rebuild/retry controls','manual search/add/reorder/save/reload','clear/save/reload','automatic relevance','automatic placement','mobile layout','keyboard focus','block insert/configure/save/render','block prevents duplicate placement','unsaved Classic draft preview/explanations','dismiss/reset/review/save/reload','per-post overrides','Classic Text/Visual insertion','shortcode alias render/duplicate protection','REST nonce enforcement','background paragraph placement/spacing/mobile'], errors};
    } catch (error) {
        await page.screenshot({path:'output/playwright/failure.png',fullPage:true});
        throw error;
    }
}
