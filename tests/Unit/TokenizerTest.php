<?php

use PHPUnit\Framework\TestCase;
use RLIC\Tokenizer;

final class TokenizerTest extends TestCase
{
    public function testStopwordsCasePunctuationNumbersAndUnicode(): void
    {
        $tokenizer = new Tokenizer(['custom']);
        $this->assertSame(['solar' => 2, 'cafe' => 1, 'বাংলা' => 1, 'energie' => 1], $tokenizer->frequencies('The SOLAR, solar! Café বাংলা ÉNERGIE 123 custom a.'));
        $this->assertSame([], $tokenizer->frequencies('the and 123 a !'));
    }
    public function testWeightsAndIndexBounds(): void
    {
        $tokenizer = new Tokenizer();
        $this->assertSame(['solar' => 9, 'battery' => 2], $tokenizer->document('Solar solar', 'battery', 'solar'));
        $this->assertSame(12000, $tokenizer->frequencies(str_repeat('solar ', 13000))['solar']);
        $text = implode(' ', array_map(static function ($id) {
            return 'term' . $id;
        }, range(1, 2100)));
        $this->assertCount(2000, $tokenizer->document('', '', $text));
    }
}
