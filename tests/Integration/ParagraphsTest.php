<?php
use PHPUnit\Framework\TestCase;
use RLIC\Paragraphs;
final class ParagraphsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        $path = getenv('RLIC_WP_PATH');
        if (!$path) { self::markTestSkipped('Disposable WordPress required for the HTML boundary.'); }
        if ('1' !== getenv('RLIC_TEST_DISPOSABLE')) { throw new RuntimeException('Disposable opt-in required.'); }
        require_once $path . '/wp-load.php';
    }
    public function testPreservesMarkupAndSkipsNestedOrUnsafeStructures(): void
    {
        $html = '<!-- wp:heading --><h2>Solar &amp; batteries</h2><!-- /wp:heading --><p class="x" title="a > b">Solar <em>panels</em> need sufficient sunlight.</p><ul><li><p>Nested solar paragraphs must be skipped.</p></li></ul><blockquote><p>Quoted solar paragraphs must be skipped.</p></blockquote><pre><p>Code solar paragraphs must be skipped.</p></pre><p>Storage batteries power homes overnight.</p>';
        $slots = Paragraphs::scan($html);
        $this->assertCount(2, $slots);
        $this->assertSame('Solar & batteries', $slots[0]['heading']);
        $selected = Paragraphs::select($slots, 2, 3);
        $this->assertSame([$slots[1]], $selected);
        $new = Paragraphs::insert($html, [$slots[0]['offset'] => '<p>INSERT</p>', $slots[1]['offset'] => '<p>INSERT</p>']);
        $this->assertSame($html, str_replace('<p>INSERT</p>', '', $new));
        $this->assertSame([], Paragraphs::scan('<p>Broken paragraph nesting <div>unsafe</p></div>'));
        $this->assertSame([], Paragraphs::scan('<p>Unclosed paragraph means no inline insertion.'));
        $this->assertSame([], Paragraphs::scan(str_repeat('x', 1048577)));
        $this->assertSame([], Paragraphs::scan(str_repeat('<!--', 10000)));
        $this->assertSame([], Paragraphs::scan(str_repeat('<br>', 10001)));
        $this->assertSame([], Paragraphs::scan(str_repeat('<div>', 65) . str_repeat('</div>', 65)));
        $this->assertSame([], Paragraphs::scan('<p class="' . str_repeat(' ', 10000)));
        $this->assertSame([], Paragraphs::scan('<p class=x<div>Malformed attributes</div></p>'));
        $this->assertCount(1, Paragraphs::scan('Literal 2 < 3 <p>A safe paragraph preserves comparisons and markup.</p>'));
        $this->assertCount(1, Paragraphs::scan('<script>const x="<p>not a paragraph</p>";</script><p>A real eligible paragraph after the script.</p>'));
    }
    public function testLinkRecognitionAndBoundedSpacing(): void
    {
        $html = '<a href="/?p=42&amp;utm_source=x">one</a><a href=\'/solar/?x=1#y\'>two</a><a href="https://evil.test/?p=7">external</a>';
        $keys = Paragraphs::links($html, 'https://site.test');
        $this->assertTrue(Paragraphs::linked($keys, 'https://site.test/?p=42', 42, 'https://site.test'));
        $this->assertTrue(Paragraphs::linked($keys, 'https://site.test/solar/', 8, 'https://site.test'));
        $this->assertFalse(Paragraphs::linked($keys, 'https://site.test/?p=7', 7, 'https://site.test'));
        $this->assertCount(12, Paragraphs::select(range(0, 119), 0, 99));
        $this->assertSame([], Paragraphs::scan('<p>Short</p>'));
    }
}
