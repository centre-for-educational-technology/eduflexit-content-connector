<?php

namespace EduFlexit\ContentConnector\Tests\Unit;

use EduFlexit\ContentConnector\Xapi\Statement;
use PHPUnit\Framework\TestCase;

class StatementTest extends TestCase
{
    public function test_reads_the_common_parts_of_a_statement(): void
    {
        $statement = Statement::fromArray([
            'actor' => ['name' => 'learner', 'mbox' => 'mailto:learner@example.org'],
            'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/answered', 'display' => ['en-US' => 'answered']],
            'object' => ['id' => 'https://vara.h5p.ee/h5p/embed/1'],
            'result' => ['success' => true, 'score' => ['raw' => 3, 'max' => 4, 'scaled' => 0.75], 'duration' => 'PT12S'],
            'timestamp' => '2026-12-01T10:00:00Z',
        ]);

        $this->assertSame('mailto:learner@example.org', $statement->actor());
        $this->assertSame('http://adlnet.gov/expapi/verbs/answered', $statement->verbId());
        $this->assertSame('answered', $statement->verbDisplay());
        $this->assertSame('https://vara.h5p.ee/h5p/embed/1', $statement->objectId());
        $this->assertSame('2026-12-01T10:00:00Z', $statement->timestamp());
        $this->assertSame([
            'success' => true,
            'completion' => null,
            'score_raw' => 3,
            'score_min' => null,
            'score_max' => 4,
            'score_scaled' => 0.75,
            'duration' => 'PT12S',
            'response' => null,
        ], $statement->result());
    }

    public function test_falls_back_to_the_verb_id_and_handles_missing_parts(): void
    {
        $statement = Statement::fromArray([
            'actor' => ['account' => ['name' => 'anon-42']],
            'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/completed'],
            'object' => [],
        ]);

        $this->assertSame('anon-42', $statement->actor());
        $this->assertSame('completed', $statement->verbDisplay());
        $this->assertNull($statement->objectId());
        $this->assertNull($statement->result());
    }

    public function test_ignores_a_malformed_score(): void
    {
        $statement = Statement::fromArray([
            'actor' => [],
            'verb' => ['id' => 'x'],
            'object' => [],
            'result' => ['score' => 'high'],
        ]);

        $this->assertNull($statement->result()['score_raw']);
    }
}
