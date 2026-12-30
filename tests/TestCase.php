<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as IlluminateTestCase;
use Laravel\Ai\Classification;
use Laravel\Ai\Responses\Data\BooleanAnswer;

class TestCase extends IlluminateTestCase
{
    use CreatesUsers;
    use HttpAssertions;

    protected function setUp(): void
    {
        parent::setUp();

        Classification::fake(fn () => [
            'spam' => new BooleanAnswer(0),
            'unsuitable' => new BooleanAnswer(0),
        ])->preventStrayClassifications();
    }

    protected function dispatch($job): void
    {
        $job->handle();
    }
}
