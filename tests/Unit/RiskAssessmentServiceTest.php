<?php

namespace Tests\Unit;

use App\Services\RiskAssessmentService;
use PHPUnit\Framework\TestCase;

class RiskAssessmentServiceTest extends TestCase
{
    public function test_it_scores_keyword_and_short_content(): void
    {
        $result = (new RiskAssessmentService)->assess('Fire damage.');

        $this->assertSame(80, $result['score']);
        $this->assertSame('high', $result['level']);
    }

    public function test_it_keeps_plain_content_low(): void
    {
        $result = (new RiskAssessmentService)->assess(
            'This is a normal article with enough context to avoid the short-content bump.'
        );

        $this->assertSame(20, $result['score']);
        $this->assertSame('low', $result['level']);
    }

    public function test_it_scores_short_plain_content_as_medium(): void
    {
        $result = (new RiskAssessmentService)->assess('Short note.');

        $this->assertSame(30, $result['score']);
        $this->assertSame('medium', $result['level']);
    }

    public function test_it_counts_keyword_risk_once_even_with_multiple_keywords(): void
    {
        $result = (new RiskAssessmentService)->assess('Fire theft accident damage.');

        $this->assertSame(80, $result['score']);
        $this->assertSame('high', $result['level']);
    }
}
