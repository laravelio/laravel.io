<?php

use App\Jobs\CreateReply;
use App\Jobs\CreateThread;
use App\Models\Subscription;
use App\Models\Thread;
use App\Models\User;
use App\Notifications\MentionNotification;
use App\Notifications\NewReplyNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class);
uses(RefreshDatabase::class);
uses(WithFaker::class);

test('users receive notifications for new replies to threads where they are subscribed to', function () {
    Notification::fake();

    $thread = Thread::factory()->create();
    [$author, $userOne, $userTwo] = User::factory()->times(3)->create();
    Subscription::factory()->create(['user_id' => $userOne->id(), 'subscriptionable_id' => $thread->id()]);
    Subscription::factory()->create(['user_id' => $userTwo->id(), 'subscriptionable_id' => $thread->id()]);

    $this->dispatch(new CreateReply(Str::uuid(), $this->faker->text(), $author, $thread));

    Notification::assertNotSentTo($author, NewReplyNotification::class);
    Notification::assertSentTo([$userOne, $userTwo], NewReplyNotification::class);
});

test('users are automatically subscribed to a thread after creating it', function () {
    $user = $this->createUser();

    $uuid = Str::uuid();

    $this->dispatch(new CreateThread($uuid, $this->faker->sentence(), $this->faker->text(), $user));

    $thread = Thread::findByUuidOrFail($uuid);

    expect($thread->hasSubscriber($user))->toBeTrue();
});

test('thread authors do not receive a notification for a thread they create', function () {
    Notification::fake();

    $author = $this->createUser();

    $this->dispatch(new CreateThread(Str::uuid(), $this->faker->sentence(), $this->faker->text(), $author));

    Notification::assertNotSentTo($author, NewReplyNotification::class);
});

test('reply authors do not receive a notification for a thread they are subscribed to', function () {
    Notification::fake();

    $thread = Thread::factory()->create();
    $author = User::factory()->create();
    Subscription::factory()->create(['user_id' => $author->id(), 'subscriptionable_id' => $thread->id()]);

    $this->dispatch(new CreateReply(Str::uuid(), $this->faker->text(), $author, $thread));

    Notification::assertNotSentTo($author, NewReplyNotification::class);
});

test('users are automatically subscribed to a thread after replying to it', function () {
    $user = $this->createUser();
    $thread = Thread::factory()->create();

    $this->dispatch(new CreateReply(Str::uuid(), $this->faker->text(), $user, $thread));

    expect($thread->hasSubscriber($user))->toBeTrue();
});

test('users can manually subscribe to threads', function () {
    $thread = Thread::factory()->create();

    $this->login();

    $response = $this->post("/forum/$thread->slug/subscribe")
        ->assertRedirect("/forum/$thread->slug");

    $this->followRedirects($response)
        ->assertSee(new HtmlString("You're now subscribed to this thread."));
});

test('users can unsubscribe from threads', function () {
    $user = $this->createUser();
    $thread = Thread::factory()->create();
    Subscription::factory()->create(['user_id' => $user->id(), 'subscriptionable_id' => $thread->id()]);

    $this->loginAs($user);

    $response = $this->post("/forum/$thread->slug/unsubscribe")
        ->assertRedirect("/forum/$thread->slug");

    $this->followRedirects($response)
        ->assertSee(new HtmlString("You're now unsubscribed from this thread."));
});

test('users can unsubscribe through a token link', function () {
    $subscription = Subscription::factory()->create();
    $thread = $subscription->subscriptionAble();

    $response = $this->get("/subscriptions/{$subscription->uuid()}/unsubscribe")
        ->assertRedirect("/forum/{$thread->slug()}");

    $this->followRedirects($response)
        ->assertDontSee("You're now unsubscribed from this thread.");

    $this->assertDatabaseMissing('subscriptions', ['uuid' => $subscription->uuid()]);
});

test('mention subscriptions respect the recipient block list', function (string $source, string $blockDirection) {
    Notification::fake();
    $sender = $this->createUser();
    $recipient = User::factory()->create([
        'username' => 'recipient',
        'allowed_notifications' => ['mention', 'reply'],
    ]);

    if ($blockDirection === 'recipient blocks sender') {
        $this->loginAs($recipient);
        $this->put('/users/'.$sender->username().'/block')->assertRedirect();
    } elseif ($blockDirection === 'sender blocks recipient') {
        $this->loginAs($sender);
        $this->put('/users/'.$recipient->username().'/block')->assertRedirect();
    }

    $this->loginAs($sender);

    if ($source === 'thread') {
        $this->post('/forum/create-thread', [
            'subject' => 'How to work with Eloquent?',
            'body' => 'Hey @recipient',
            'tags' => [],
        ])->assertRedirect();
        $thread = Thread::where('author_id', $sender->id())->sole();
    } else {
        $thread = Thread::factory()->create();
        $this->post('/replies', [
            'body' => 'Hey @recipient',
            'replyable_id' => $thread->id(),
            'replyable_type' => Thread::TABLE,
        ])->assertRedirect();
    }

    if ($blockDirection === 'recipient blocks sender') {
        Notification::assertNotSentTo($recipient, MentionNotification::class);
    } else {
        Notification::assertSentTo($recipient, MentionNotification::class);
    }

    // A separate request must not turn a suppressed mention into a reply notification.
    $this->post('/replies', [
        'body' => 'A later follow-up without a mention.',
        'replyable_id' => $thread->id(),
        'replyable_type' => Thread::TABLE,
    ])->assertRedirect();

    if ($blockDirection === 'recipient blocks sender') {
        Notification::assertNotSentTo($recipient, NewReplyNotification::class);
        expect($thread->hasSubscriber($recipient))->toBeFalse();
    } else {
        Notification::assertSentTo($recipient, NewReplyNotification::class);
        expect($thread->hasSubscriber($recipient))->toBeTrue();
    }
})->with(['thread', 'reply'])->with(['no block', 'recipient blocks sender', 'sender blocks recipient']);
