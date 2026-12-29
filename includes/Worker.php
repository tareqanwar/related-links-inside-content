<?php

namespace RLIC;

/** Wires durable jobs to document indexing and recommendation computation. */
final class Worker
{
    private $index;
    private $recommendations;
    private $queue;

    public function __construct(Index $index, Recommendations $recommendations, Queue $queue)
    {
        $this->index = $index;
        $this->recommendations = $recommendations;
        $this->queue = $queue;
    }

    public function run(int $limit = 100, float $seconds = 8.0): array
    {
        update_option('rlic_worker_heartbeat', time(), false);
        $this->index->batch();
        $result = $this->queue->process(function ($id, $kind, $payload) {
            return 'index' === $kind ? $this->index->update($id, !empty($payload['force'])) : $this->recommendations->refresh($id);
        }, $limit, $seconds);
        $this->index->reconcile();
        return $result;
    }
}
