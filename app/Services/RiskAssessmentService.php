<?php

namespace App\Services;

class RiskAssessmentService
{
    private const BASE_SCORE = 20;

    private const KEYWORD_SCORE = 50;

    private const SHORT_CONTENT_SCORE = 10;

    private const SHORT_CONTENT_LIMIT = 50;

    private const MAX_SCORE = 100;

    private const KEYWORDS = ['accident', 'fire', 'theft', 'damage'];

    /**
     * @return array{score:int, level:string}
     */
    public function assess(string $content): array
    {
        $score = self::BASE_SCORE;
        $normalized = mb_strtolower($content);

        foreach (self::KEYWORDS as $keyword) {
            if (str_contains($normalized, $keyword)) {
                $score += self::KEYWORD_SCORE;
                break;
            }
        }

        if (mb_strlen(trim($content)) < self::SHORT_CONTENT_LIMIT) {
            $score += self::SHORT_CONTENT_SCORE;
        }

        $score = min($score, self::MAX_SCORE);

        return [
            'score' => $score,
            'level' => match (true) {
                $score < 30 => 'low',
                $score < 70 => 'medium',
                default => 'high',
            },
        ];
    }
}
