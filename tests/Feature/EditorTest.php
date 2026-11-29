<?php

use App\Livewire\Editor;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class);
uses(RefreshDatabase::class);

test('editor previews escape scripts and remove unsafe links', function () {
    Livewire::test(Editor::class)
        ->set('body', '<script>alert(document.cookie);</script>'."\n\n".'[unsafe link](javascript:alert(1))')
        ->call('preview')
        ->assertSee('&lt;script&gt;alert(document.cookie);&lt;/script&gt;', false)
        ->assertSee('<a>unsafe link</a>', false)
        ->assertDontSee('<script>alert(document.cookie);</script>', false);
});

test('participants are rendered when mentions are invoked', function () {
    $participants = User::factory()->count(3)->create();

    Livewire::test(Editor::class, ['participants' => $participants, 'hasMentions' => true])
        ->call('getUsers', '')
        ->assertSee($participants->first()->username())
        ->assertSee($participants->get(1)->username())
        ->assertSee($participants->get(2)->username());
});

test('users are returned when a query is made for mentions', function () {
    $userOne = User::factory()->create(['username' => 'joedixon']);
    $userTwo = User::factory()->create(['username' => 'driesvints']);

    Livewire::test(Editor::class, ['hasMentions' => true])
        ->call('getUsers', 'jo')
        ->assertSee($userOne->username())
        ->assertDontSee($userTwo->username());
});

test('participants are prioritised over users', function () {
    $participants = User::factory()
        ->count(2)
        ->state(new Sequence(
            ['username' => 'joedixon'],
            ['username' => 'driesvints'],
        ))
        ->create();
    User::factory()->create(['username' => 'janedoe']);

    Livewire::test(Editor::class, ['participants' => $participants, 'hasMentions' => true])
        ->call('getUsers', 'j')
        ->assertSeeInOrder(['joedixon', 'janedoe']);
});

test('editor mention payloads only contain public user fields', function (?string $query) {
    $this->login();

    $participant = User::factory()->create([
        'name' => 'Alice Participant',
        'username' => 'alice',
        'email' => 'private-participant@example.com',
        'banned_reason' => 'Private participant note',
    ]);
    $match = User::factory()->create([
        'name' => 'Alicia Match',
        'username' => 'alicia',
        'email' => 'private-match@example.com',
        'banned_reason' => 'Private match note',
    ]);
    $publicParticipant = ['id' => $participant->id(), 'name' => 'Alice Participant', 'username' => 'alice'];
    $publicMatch = ['id' => $match->id(), 'name' => 'Alicia Match', 'username' => 'alicia'];

    $editor = Livewire::test(Editor::class, ['participants' => $participant->newCollection([$participant]), 'hasMentions' => true]);
    $expectedUsers = [];

    if ($query !== null) {
        $expectedUsers = $query === '' ? [$publicParticipant] : [$publicParticipant, $publicMatch];
        $editor->call('getUsers', $query)
            ->assertReturned(fn ($users) => array_values($users) === $expectedUsers)
            ->assertJsonMissing(['email' => 'private-participant@example.com'])
            ->assertJsonMissing(['email' => 'private-match@example.com']);
    }

    $editor->assertSnapshotSet('participants', [$publicParticipant])
        ->assertSnapshotSet('users', fn ($users) => array_values($users) === $expectedUsers);

    expect(json_encode($editor->snapshot))->not->toContain(
        'private-participant@example.com',
        'private-match@example.com',
        'Private participant note',
        'Private match note',
    );
})->with(['initial snapshot' => [null], 'participants' => [''], 'search' => ['ali']]);

test('users are not queried when hasMentions is turned off', function () {
    $users = User::factory()
        ->count(2)
        ->state(new Sequence(
            ['username' => 'joedixon'],
            ['username' => 'driesvints'],
        ))
        ->create();

    Livewire::test(Editor::class)
        ->call('getUsers', 'j')
        ->assertDontSee($users->first()->username());
});

test('no users are returned when query returns no results', function () {
    $users = User::factory()
        ->count(2)
        ->state(new Sequence(
            ['username' => 'joedixon'],
            ['username' => 'driesvints'],
        ))
        ->create();

    Livewire::test(Editor::class, ['hasMentions' => true])
        ->call('getUsers', 'b')
        ->assertDontSee($users->first()->username())
        ->assertDontSee($users->get(1)->username());
});
