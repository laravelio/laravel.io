<?php

use App\Jobs\DeleteUser;
use App\Models\Article;
use App\Models\Reply;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Scout\EngineManager;
use Laravel\Scout\Engines\NullEngine;
use Tests\TestCase;

uses(TestCase::class);
uses(RefreshDatabase::class);

test('we can delete a user with replies', function () {
    $user = User::factory()->create();
    $thread = Thread::factory()->create(['author_id' => $user->id()]);
    Reply::factory()->create(['replyable_id' => $thread->id()]);
    Reply::factory()->create(['author_id' => $user->id()]);

    $this->loginAsAdmin();
    $this->dispatch(new DeleteUser($user));

    $this->assertDatabaseMissing('users', ['id' => $user->id()]);
    $this->assertDatabaseMissing('threads', ['author_id' => $user->id()]);
    $this->assertDatabaseMissing('replies', ['replyable_id' => $thread->id()]);
    $this->assertDatabaseMissing('replies', ['author_id' => $user->id()]);
});

test('deleting a user removes their articles from the search index', function () {
    $engine = new class extends NullEngine
    {
        public array $records = [];

        public function update($models)
        {
            foreach ($models as $model) {
                $this->records[$model->searchableAs()][$model->getScoutKey()] = $model->toSearchableArray();
            }
        }

        public function delete($models)
        {
            foreach ($models as $model) {
                unset($this->records[$model->searchableAs()][$model->getScoutKey()]);
            }
        }
    };

    app(EngineManager::class)->extend('memory', fn () => $engine);
    config(['scout.driver' => 'memory', 'scout.queue' => false]);

    $user = User::factory()->create();
    $articles = Article::factory()->approved()->count(2)->create([
        'author_id' => $user->id(),
        'submitted_at' => now()->subDay(),
    ]);
    $otherArticle = Article::factory()->approved()->create(['submitted_at' => now()->subDay()]);

    expect($engine->records['articles'])->toHaveCount(3);

    $this->dispatch(new DeleteUser($user));

    $this->assertDatabaseMissing('users', ['id' => $user->id()]);
    $this->assertDatabaseMissing('articles', ['author_id' => $user->id()]);
    $this->assertDatabaseHas('articles', ['id' => $otherArticle->id()]);

    expect($engine->records['articles'])
        ->toHaveCount(1)
        ->toHaveKey($otherArticle->id());

    foreach ($articles as $article) {
        expect($engine->records['articles'])->not->toHaveKey($article->id());
    }
});
