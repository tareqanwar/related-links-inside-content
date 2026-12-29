async (page) => {
    const fixture = __FIXTURE__, base = 'http://127.0.0.1:18892', errors = [];
    page.on('pageerror', error => errors.push(error.message));
    function assert(value, message) { if (!value) { throw new Error(message); } }
    try {
        await page.goto(base + '/?p=' + fixture.source);
        const inline = page.locator('.rlic-inline');
        await inline.getByRole('link', {name:'Solar battery installation checklist',exact:true}).waitFor({timeout:500});
        assert(await inline.count() === 1, 'Inline count or destination deduplication failed');
        assert(await inline.evaluate(el => el.previousElementSibling.textContent.includes('Solar battery storage installation')), 'Paragraph spacing was ignored');
        assert(await page.locator('.rlic-related').count() === 0, 'Inline placement also appended an end list');
        await page.setViewportSize({width:390,height:844});
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'Inline mobile layout overflows');
        await page.screenshot({path:'output/playwright/inline-mobile.png',fullPage:true});
        assert(errors.length === 0, 'JavaScript errors: ' + errors.join('; '));
        return {passed:true,flows:['bounded background worker','paragraph placement/spacing/mobile'],errors};
    } catch (error) {
        await page.screenshot({path:'output/playwright/inline-failure.png',fullPage:true});
        throw error;
    }
}
