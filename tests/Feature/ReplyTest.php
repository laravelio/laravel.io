<?php

use App\Livewire\EditReply;
use App\Mail\MentionEmail;
use App\Models\Reply;
use App\Models\Thread;
use App\Models\User;
use App\Notifications\MentionNotification;
use App\Rules\InvalidMentionRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class);
uses(RefreshDatabase::class);

test('users can add a reply to a thread', function () {
    $thread = Thread::factory()->create(['subject' => 'The first thread', 'slug' => 'the-first-thread']);

    $this->login();

    $this->post('/replies', [
        'body' => 'The first reply',
        'replyable_id' => $thread->id,
        'replyable_type' => Thread::TABLE,
    ])
        ->assertSessionHas('success', 'Reply successfully added!');
});

test('only staff can reply to locked threads', function (int $type, bool $ownsThread) {
    $user = $this->login(['type' => $type]);
    $moderator = User::factory()->moderator()->create();
    $thread = Thread::factory()->create([
        'author_id' => $ownsThread ? $user->id() : $moderator->id(),
        'created_at' => now(),
        'locked_at' => now(),
        'locked_by' => $moderator->id(),
    ]);

    $response = $this->post('/replies', [
        'body' => 'A reply to a locked thread',
        'replyable_id' => $thread->id(),
        'replyable_type' => Thread::TABLE,
    ]);

    $reply = ['author_id' => $user->id(), 'replyable_id' => $thread->id(), 'replyable_type' => Thread::TABLE, 'body' => 'A reply to a locked thread'];

    if ($type === User::DEFAULT) {
        $this->assertDatabaseMissing('replies', $reply);
        $response->assertForbidden();
    } else {
        $response->assertRedirect(route('thread', $thread->slug()))
            ->assertSessionHas('success', 'Reply successfully added!');
        $this->assertDatabaseHas('replies', $reply);
    }
})->with([
    'regular member' => [User::DEFAULT, false],
    'thread owner' => [User::DEFAULT, true],
    'moderator' => [User::MODERATOR, false],
    'admin' => [User::ADMIN, false],
]);

test('edit reply component is present on the page', function () {
    $user = $this->createUser();
    $thread = Thread::factory()->create(['slug' => 'the-first-thread']);
    Reply::factory()->create(['author_id' => $user->id(), 'replyable_id' => $thread->id()]);

    $this->loginAs($user);

    $this->get("/forum/{$thread->slug()}")
        ->assertSee('Update reply');
});

test('edit reply component is not present on the page when not owned by user', function () {
    $thread = Thread::factory()->create(['slug' => 'the-first-thread']);
    Reply::factory()->create(['replyable_id' => $thread->id()]);

    $this->login();

    $this->get("/forum/{$thread->slug()}")
        ->assertDontSee('Update reply');
});

test('users can edit a reply', function () {
    $user = $this->createUser();
    $thread = Thread::factory()->create(['slug' => 'the-first-thread']);
    $reply = Reply::factory()->create(['author_id' => $user->id(), 'replyable_id' => $thread->id()]);

    $this->actingAs($user);

    Livewire::test(EditReply::class, ['reply' => $reply])
        ->call('updateReply', 'Hope this helps!');

    $this->assertSame('Hope this helps!', $reply->fresh()->body());
});

test('users cannot edit a reply they do not own', function () {
    $reply = Reply::factory()->create();

    $this->login();

    Livewire::test(EditReply::class, ['reply' => $reply])
        ->call('updateReply', 'Hope this helps!')
        ->assertForbidden();
});

test('users cannot delete a reply they do not own', function () {
    $reply = Reply::factory()->create();

    $this->login();

    $this->delete("/replies/{$reply->id}")
        ->assertForbidden();
});

test('users cannot mark a reply as the solution of the thread if they do not own the thread', function () {
    $user = User::factory()->create();
    $thread = Thread::factory()->create(['author_id' => $user->id(), 'slug' => 'the-first-thread']);
    $reply = Reply::factory()->create(['replyable_id' => $thread->id()]);

    $this->login();

    $this->put('/forum/the-first-thread/mark-solution/'.$reply->id())
        ->assertForbidden();
});

test('users cannot see the option to reply if the latest activity is older than six months', function () {
    $thread = Thread::factory()->old()->create();

    $this->login();

    $this->get("/forum/{$thread->slug}")
        ->assertDontSee('value="Reply"')
        ->assertSeeText(
            'The last reply to this thread was more than six months ago. Please consider opening a new thread if you have a similar question.',
        );
});

test('users cannot reply to a thread if the latest activity is older than six months', function () {
    $thread = Thread::factory()->old()->create();

    $this->login();

    $this->post('/replies', [
        'body' => 'The first reply',
        'replyable_id' => $thread->id,
        'replyable_type' => Thread::TABLE,
    ])->assertForbidden();
});

test('verified users can see the reply input', function () {
    $thread = Thread::factory()->create();

    $this->login();

    $this->get("/forum/{$thread->slug}")
        ->assertSee(new HtmlString(
            'name="body"'
        ));
});

test('unverified users cannot see the reply input', function () {
    $thread = Thread::factory()->create();

    $this->login(['email_verified_at' => null]);

    $this->get("/forum/{$thread->slug}")
        ->assertDontSee(new HtmlString(
            'name="body"'
        ))
        ->assertSeeText(new HtmlString(
            'You\'ll need to verify your account before participating in this thread.'
        ));
});

test('replyable activity is updated when reply is created', function () {
    $thread = Thread::factory()->create(['subject' => 'The first thread', 'slug' => 'the-first-thread']);

    $this->login();

    $this->post('/replies', [
        'body' => 'The first reply',
        'replyable_id' => $thread->id,
        'replyable_type' => Thread::TABLE,
    ]);

    $this->assertNotNull($thread->fresh()->last_activity_at);
});

test('replyable updated_at timestamp is not touched when reply is created', function () {
    $thread = Thread::factory()->create(['subject' => 'The first thread', 'slug' => 'the-first-thread', 'updated_at' => '1970-01-01']);

    $this->login();

    $this->post('/replies', [
        'body' => 'The first reply',
        'replyable_id' => $thread->id,
        'replyable_type' => Thread::TABLE,
    ]);

    $this->assertSame('1970-01-01', $thread->fresh()->updated_at->format('Y-m-d'));
});

test('users are notified by email when mentioned in a reply body', function () {
    Notification::fake();
    $user = User::factory()->create(['username' => 'janedoe']);
    $thread = Thread::factory()->create(['subject' => 'The first thread', 'slug' => 'the-first-thread']);

    $this->login();

    $this->post('/replies', [
        'body' => 'Hey @janedoe',
        'replyable_id' => $thread->id,
        'replyable_type' => Thread::TABLE,
    ]);

    Notification::assertSentTo($user, MentionNotification::class, function ($notification) use ($user) {
        return $notification->toMail($user) instanceof MentionEmail;
    });
});

test('users provided with a UI notification when mentioned in a reply body', function () {
    $user = User::factory()->create(['username' => 'janedoe']);
    $thread = Thread::factory()->create(['subject' => 'The first thread', 'slug' => 'the-first-thread']);

    $this->login();

    $this->post('/replies', [
        'body' => 'Hey @janedoe',
        'replyable_id' => $thread->id,
        'replyable_type' => Thread::TABLE,
    ]);

    $tested = false;

    foreach (DatabaseNotification::all() as $notification) {
        if ($notification->type === MentionNotification::class) {
            $this->assertSame($user->id, (int) $notification->notifiable_id);
            $this->assertSame('users', $notification->notifiable_type);
            $this->assertSame('mention', $notification->data['type']);
            $this->assertSame('The first thread', $notification->data['replyable_subject']);

            $tested = true;
        }
    }

    $this->assertTrue($tested);
});

test('users are not notified when mentioned in an edited reply', function () {
    Notification::fake();

    $user = $this->createUser();
    $thread = Thread::factory()->create(['slug' => 'the-first-thread']);
    Reply::factory()->create(['author_id' => $user->id(), 'replyable_id' => $thread->id()]);

    $this->loginAs($user);

    $this->put('/replies/1', [
        'body' => 'The updated reply',
    ]);

    Notification::assertNothingSent();
});

test('cannot fake a mention when creating a reply', function () {
    $thread = Thread::factory()->create(['subject' => 'The first thread', 'slug' => 'the-first-thread']);

    $this->login();

    $response = $this->post('/replies', [
        'body' => 'Hey [@joedixon](https://somethingnasty.com)',
        'replyable_id' => $thread->id,
        'replyable_type' => Thread::TABLE,
    ]);

    $response->assertSessionHas('error', 'Something went wrong. Please review the fields below.');
    $response->assertSessionHasErrors(['body' => 'The body field contains an invalid mention.']);
});

test('users cannot edit a reply with a fake mention', function () {
    $user = $this->createUser();
    $thread = Thread::factory()->create(['slug' => 'the-first-thread']);
    $reply = Reply::factory()->create(['author_id' => $user->id(), 'replyable_id' => $thread->id()]);

    $this->actingAs($user);

    Livewire::test(EditReply::class, ['reply' => $reply])
        ->call('updateReply', 'Hey [@joedixon](https://somethingnasty.com)')
        ->assertHasErrors(['body' => InvalidMentionRule::class]);
});
