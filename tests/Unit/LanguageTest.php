<?php
use PHPUnit\Framework\TestCase;
use RLIC\Language;
use RLIC\Tokenizer;
final class LanguageTest extends TestCase
{
    public function testLanguageNormalizationAndInference(): void
    {
        $this->assertSame('fr', Language::normalize('fr_CA'));
        $this->assertSame('', Language::normalize('en<script>'));
        $this->assertSame('fr', Language::infer('Les panneaux sont dans une maison pour les besoins avec une batterie.', 'en'));
        $this->assertSame('bn', Language::infer('বাগানের সবজির জন্য কম্পোস্ট তৈরি করা হয় এবং এটি মাটির জন্য ভালো।', 'en'));
        $this->assertSame('ja', Language::infer('写真のカメラ設定', 'en'));
        $this->assertSame('es', Language::infer('Hola', 'es_ES'));
    }
    public function testBoundedUtf8AndLanguageSpecificFeatures(): void
    {
        $tokenizer = new Tokenizer();
        $this->assertSame(['battery' => 2, 'panel' => 1], $tokenizer->frequencies('Battery batteries panels'));
        $this->assertSame(['cafe' => 2], $tokenizer->frequencies('les café CAFE pour une', 'fr'));
        $this->assertSame([], $tokenizer->frequencies(str_repeat('!', 262144) . ' hiddenword'));
        $this->assertSame(['solar' => 1], $tokenizer->frequencies("\xff solar"));
        $features = $tokenizer->fields('Solar panels', '', 'Solar solar batteries');
        $this->assertSame(['title' => 2, 'excerpt' => 0, 'body' => 3], $features['lengths']);
        $this->assertSame(['solar' => 6, 'panel' => 4, 'battery' => 1], $features['terms']);
        $this->assertNotSame($tokenizer->signature(), (new Tokenizer(['solar']))->signature());
    }
}
