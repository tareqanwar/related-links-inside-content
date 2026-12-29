<?php

use PHPUnit\Framework\TestCase;
use RLIC\Ranker;

final class RankerTest extends TestCase
{
    public function testBm25RarityLengthAndFrequency(): void
    {
        $ranker = new Ranker();
        $score = $ranker->score(['solar' => 4], ['solar' => 3], ['solar' => 2], 100, 50, 50);
        $this->assertGreaterThan(0, $score);
        $this->assertSame(0.0, $ranker->score(['solar' => 4, 'battery' => 2], ['solar' => 3], ['solar' => 2], 100, 50, 50));
        $this->assertGreaterThan($ranker->score(['solar' => 4], ['solar' => 3], ['solar' => 90], 100, 50, 50), $score);
        $this->assertGreaterThan($ranker->score(['solar' => 4], ['solar' => 3], ['solar' => 2], 100, 50, 500), $score);
        $this->assertGreaterThan($score, $ranker->score(['solar' => 4], ['solar' => 6], ['solar' => 2], 100, 50, 50));
        $this->assertSame(0.0, $ranker->score(['solar' => 4], [], ['solar' => 2], 100, 50, 50));
        $this->assertSame(0.0, $ranker->score(['solar' => 4], ['solar' => 3], [], 100, 50, 50));
        foreach ([[0, 1, 1], [1, 0, 1], [1, 1, 0]] as $invalid) {
            $this->assertSame(0.0, $ranker->score([], [], [], $invalid[0], $invalid[1], $invalid[2]));
        }
        $this->assertGreaterThan(0, $ranker->score(['solar' => 1], ['solar' => 1], ['solar' => 1000], 10, 10, 10));
    }
    public function testModesDeduplicationOrderingAndBounds(): void
    {
        $ranker = new Ranker();
        $scores = [4 => 3, 3 => 3, 5 => 0, 6 => -1, 7 => 7];
        $this->assertSame([7, 3, 4], $ranker->order($scores, [4, 4, 0, -1, 9], 'automatic', 12));
        $this->assertSame([4, 9], $ranker->order($scores, [4, 4, 0, -1, 9], 'manual', 12));
        $this->assertSame([4, 9, 7, 3], $ranker->order($scores, [4, 9], 'hybrid', 12));
        $this->assertSame([4], $ranker->order($scores, [4, 9], 'hybrid', 0));
        $this->assertCount(60, $ranker->order([], range(1, 100), 'manual', 99));
    }
}
