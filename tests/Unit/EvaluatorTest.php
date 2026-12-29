<?php
use PHPUnit\Framework\TestCase;
use RLIC\Evaluator;
use RLIC\Ranker;
final class EvaluatorTest extends TestCase
{
    public function testGradedMetricsAndDuplicatePenalty(): void
    {
        $evaluation = new Evaluator();
        $this->assertSame(1.0, $evaluation->evaluate([1,2,3], [1=>3,2=>2,3=>1])['ndcg']);
        $this->assertLessThan(1, $evaluation->evaluate([3,2,1], [1=>3,2=>2,3=>1])['ndcg']);
        $this->assertLessThan(1, $evaluation->evaluate([1,1,2], [1=>3,2=>2])['ndcg']);
        $this->assertSame(0.0, $evaluation->evaluate([], [])['ndcg']);
        $this->assertSame(0, $evaluation->evaluate([], [])['precision']);
    }
    public function testFieldNormalizationAndConservativeEvidence(): void
    {
        $ranker = new Ranker(); $query = ['solar'=>4,'battery'=>4]; $df=['solar'=>2,'battery'=>2];
        $title = $ranker->scoreFields($query, ['title'=>['solar'=>1,'battery'=>1]], $df, 100, ['title'=>4,'body'=>500], ['title'=>4,'body'=>20000], $query);
        $body = $ranker->scoreFields($query, ['body'=>['solar'=>200,'battery'=>200]], $df, 100, ['title'=>4,'body'=>500], ['title'=>4,'body'=>20000], $query);
        $this->assertGreaterThan($body, $title);
        $this->assertSame(0.0, $ranker->scoreFields($query, ['body'=>['solar'=>1]], ['solar'=>50], 100, [], [], $query));
        $this->assertGreaterThan(0, $ranker->scoreFields($query, ['title'=>['solar'=>1]], ['solar'=>1], 100, [], [], $query));
        $this->assertSame(0.0, $ranker->scoreFields($query, ['body'=>['solar'=>1,'battery'=>1]], ['solar'=>100,'battery'=>100], 100, [], [], $query));
        $signatures = [1=>['title'=>['solar','battery','capacity'],'body_hash'=>'same'],2=>['title'=>['different'],'body_hash'=>'same'],3=>['title'=>['solar','battery','capacity']],4=>['title'=>['garden','soil','compost'],'body_hash'=>'other']];
        $this->assertSame([1,4], $ranker->diversify([1,2,3,4], $signatures));
    }
}
