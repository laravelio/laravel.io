<?php

use App\Models\Article;
use App\Models\SocialAccount;
use App\Notifications\PostArticleToBluesky;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['lio.x.client_id' => 'client', 'lio.x.client_secret' => 'secret']);
    Http::preventStrayRequests();
    Notification::fake();
});

test('only admins can authorize X and the callback requires the original session state', function () {
    $this->loginAsModerator();
    $this->get('login/x')->assertForbidden();
    $this->get('auth/x')->assertForbidden();

    $this->loginAsAdmin(['email' => 'admin@example.com', 'username' => 'admin', 'github_username' => 'admin']);
    $this->get('login/x')->assertRedirect();
    $this->get('auth/x?state=wrong&code=invalid')->assertForbidden();
    Http::assertNothingSent();
});

test('authorization only stores encrypted credentials for laravelio', function (string $username, bool $accepted) {
    $this->loginAsAdmin();
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response(['access_token' => 'access', 'refresh_token' => 'refresh']),
        'api.x.com/2/users/me' => Http::response(['data' => ['username' => $username]]),
    ]);

    $redirect = $this->get(route('login.x'))->assertRedirect()->headers->get('Location');
    parse_str(parse_url($redirect, PHP_URL_QUERY), $query);
    expect($query['redirect_uri'])->toBe(url('auth/x'))
        ->and($query['scope'])->toContain('offline.access', 'tweet.write');

    $this->get("auth/x?state={$query['state']}&code=valid")->assertRedirect(route('home'))
        ->assertSessionHas($accepted ? 'success' : 'error');

    Http::assertSent(fn (Request $request) => ($request['code'] ?? null) === 'valid'
        && sodium_bin2base64(hash('sha256', $request['code_verifier'], true), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING) === $query['code_challenge']);

    if ($accepted) {
        $account = SocialAccount::where('type', 'x')->sole();
        expect($account->refresh_token)->toBe('refresh')
            ->and($account->getRawOriginal('refresh_token'))->not->toBe('refresh');
    } else {
        $this->assertDatabaseEmpty('social_accounts');
    }
})->with([['laravelio', true], ['driesvints', false]]);

test('X shares one newly approved article per run in submission order', function () {
    $this->freezeSecond();
    SocialAccount::create(['type' => 'x', 'refresh_token' => 'initial']);
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response(['access_token' => 'access', 'refresh_token' => 'rotated']),
        'api.x.com/2/tweets' => Http::sequence()
            ->push(['data' => ['id' => '101']])
            ->push(['data' => ['id' => '102']])
            ->push(['data' => ['id' => '103']]),
    ]);

    $user = $this->createUser(['twitter' => '@johndoe']);
    $articles = Article::factory()->state(['author_id' => $user->id(), 'approved_at' => now(), 'shared_at' => now()]);
    $articles->create(['submitted_at' => now()->subDays(5), 'approved_at' => now()->subDay()]);
    $articles->create(['submitted_at' => now()->subDays(4), 'declined_at' => now()]);
    $articles->create(['submitted_at' => now()->subDays(3), 'tweet_id' => 99]);
    $last = $articles->create(['submitted_at' => now()]);
    $first = $articles->create(['submitted_at' => now()->subDays(2)]);
    $second = $articles->create(['submitted_at' => now()->subDay()]);

    $this->travel(1)->hour();
    $this->artisan('lio:post-article-to-social-media')->assertSuccessful();
    expect($first->fresh()->tweet_id)->toBe(101)
        ->and($first->fresh()->tweeted_at->equalTo(now()))->toBeTrue()
        ->and($second->fresh()->tweeted_at)->toBeNull();
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer access')
        && $request['text'] === "{$first->title()} by @johndoe\n\n".route('articles.show', $first->slug()));

    $this->artisan('lio:post-article-to-social-media')->assertSuccessful();
    expect($second->fresh()->tweet_id)->toBe(102)->and($last->fresh()->tweet_id)->toBeNull();

    $this->artisan('lio:post-article-to-social-media')->assertSuccessful();
    expect($last->fresh()->tweet_id)->toBe(103);
    Notification::assertNothingSent();
});

test('a failed X post retries with the rotated token without repeating Bluesky', function () {
    $other = SocialAccount::create(['type' => 'other', 'refresh_token' => 'unrelated']);
    SocialAccount::create(['type' => 'x', 'refresh_token' => 'initial']);
    Http::fake([
        'api.x.com/2/oauth2/token' => Http::response(['access_token' => 'access', 'refresh_token' => 'rotated']),
        'api.x.com/2/tweets' => Http::sequence()->pushStatus(503)->push(['data' => ['id' => '123']]),
    ]);
    $article = Article::factory()->create([
        'author_id' => $this->createUser(['twitter' => null])->id(),
        'submitted_at' => now(),
        'approved_at' => now(),
    ]);

    expect(fn () => $this->artisan('lio:post-article-to-social-media')->run())->toThrow(RequestException::class);
    expect($article->fresh()->tweet_id)->toBeNull()->and($article->fresh()->tweeted_at)->toBeNull();
    $this->artisan('lio:post-article-to-social-media')->assertSuccessful();
    Http::assertSent(fn (Request $request) => ($request['refresh_token'] ?? null) === 'initial');
    Http::assertSent(fn (Request $request) => ($request['refresh_token'] ?? null) === 'rotated');
    expect($other->fresh()->refresh_token)->toBe('unrelated');
    Http::assertSent(fn (Request $request) => str_contains($request['text'] ?? '', 'by John Doe'));
    expect($article->fresh()->tweet_id)->toBe(123);
    Notification::assertSentTimes(PostArticleToBluesky::class, 1);
});
