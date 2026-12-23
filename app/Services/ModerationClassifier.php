<?php

namespace App\Services;

use Laravel\Ai\Classification;
use Laravel\Ai\Classification\Boolean;
use Laravel\Ai\Responses\Data\BooleanAnswer;
use UnexpectedValueException;

final class ModerationClassifier
{
    public function shouldReject(array $state, string $question, string $instructions): bool
    {
        $answer = Classification::of($state)
            ->question($question, new Boolean($instructions))
            ->timeout(config('lio.moderation.timeout'))
            ->classify(
                provider: config('lio.moderation.provider'),
                model: config('lio.moderation.model'),
            )
            ->answer($question);

        if (! $answer instanceof BooleanAnswer || $answer->probability < 0 || $answer->probability > 1) {
            throw new UnexpectedValueException('Invalid moderation probability.');
        }

        return $answer->isTrue(threshold: 0.99);
    }
}
