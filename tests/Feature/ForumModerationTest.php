<?php

use App\Livewire\EditReply;
use App\Models\Reply;
use App\Models\Tag;
use App\Models\Thread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Classification;
use Laravel\Ai\Responses\Data\BooleanAnswer;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('users can revise and resubmit a post flagged as spam', function (string $type) {
    $user = $this->createUser();
    $thread = Thread::factory()->create(['created_at' => now()]);
    $tag = Tag::factory()->create();
    $this->loginAs($user);
    Classification::fake([
        ['spam' => new BooleanAnswer(0.99)],
        ['spam' => new BooleanAnswer(0.989)],
    ])->preventStrayClassifications();

    $url = $type === 'thread' ? '/forum/create-thread' : '/replies';
    $data = $type === 'thread'
        ? ['subject' => 'Buy this product', 'body' => 'Spam advertisement', 'tags' => [$tag->id()]]
        : ['body' => 'Spam advertisement', 'replyable_id' => $thread->id(), 'replyable_type' => Thread::TABLE];

    $this->post($url, $data)->assertSessionHasErrors([
        'body' => 'Your post was flagged as spam. Please revise it and try again.',
    ])->assertSessionMissing('success');

    expect($user->fresh()->isBanned())->toBeFalse();
    $this->assertDatabaseMissing($type === 'thread' ? 'threads' : 'replies', ['body' => 'Spam advertisement']);

    $data['body'] = 'How do I retry a failed queue job?';
    if ($type === 'thread') {
        $data['subject'] = 'Retrying jobs';
    }

    $this->post($url, $data)->assertSessionHasNoErrors();
    $this->assertDatabaseHas($type === 'thread' ? 'threads' : 'replies', ['body' => $data['body']]);
})->with(['thread', 'reply']);

test('spam reply edits show validation errors and preserve the published reply', function () {
    $user = $this->createUser();
    $reply = Reply::factory()->create(['author_id' => $user->id(), 'body' => 'Original answer']);
    $this->loginAs($user);
    Classification::fake([['spam' => new BooleanAnswer(1)]])->preventStrayClassifications();

    Livewire::test(EditReply::class, ['reply' => $reply])
        ->call('updateReply', 'Spam advertisement')
        ->assertHasErrors('body')
        ->assertNotDispatched('replyEdited');

    expect($reply->fresh()->body())->toBe('Original answer')
        ->and($user->fresh()->isBanned())->toBeFalse();
});
