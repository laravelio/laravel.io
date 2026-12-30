<?php

namespace App\Social;

use App\Models\Article;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

final class X
{
    public function connect(string $code, string $verifier): bool
    {
        $tokens = $this->tokens([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'code_verifier' => $verifier,
            'redirect_uri' => route('auth.x'),
        ]);

        $username = Http::withToken($tokens['access_token'])->get('https://api.x.com/2/users/me')
            ->throw()->json('data.username');

        if (strtolower((string) $username) !== 'laravelio') {
            return false;
        }

        Cache::store('database')->lock('x:publish', 120)->block(5, function () use ($tokens) {
            SocialAccount::updateOrCreate(['type' => 'x'], ['refresh_token' => $tokens['refresh_token']]);
        });

        return true;
    }

    public function publishNextArticle(): void
    {
        if (! config('lio.x.client_id') || ! config('lio.x.client_secret')) {
            return;
        }

        Cache::store('database')->lock('x:publish', 120)->get(function () {
            if (! $account = SocialAccount::firstWhere('type', 'x')) {
                return;
            }

            $article = Article::published()
                ->whereNull('tweet_id')
                ->where('approved_at', '>=', $account->created_at)
                ->oldest('submitted_at')->first();

            if (! $article) {
                return;
            }

            $tokens = $this->tokens([
                'grant_type' => 'refresh_token',
                'refresh_token' => $account->refresh_token,
            ]);

            $account->update(['refresh_token' => $tokens['refresh_token']]);

            $author = $article->author();
            $handle = ltrim((string) $author->twitter(), '@');
            $by = preg_match('/^[a-zA-Z0-9_]{1,15}$/D', $handle) ? '@'.$handle : Str::limit($author->name(), 45);
            $url = route('articles.show', $article->slug());

            $id = Http::withToken($tokens['access_token'])
                ->withHeader('Idempotency-Key', 'article-'.$article->uuid)
                ->post('https://api.x.com/2/tweets', ['text' => "{$article->title()} by {$by}\n\n{$url}"])
                ->throw()->json('data.id');

            if (! $id || ! ctype_digit((string) $id)) {
                throw new RuntimeException('X did not return a post ID.');
            }

            $article->update(['tweet_id' => $id, 'tweeted_at' => now()]);
        });
    }

    private function tokens(array $fields): array
    {
        $clientId = config('lio.x.client_id');
        $tokens = Http::asForm()->withBasicAuth($clientId, config('lio.x.client_secret'))
            ->post('https://api.x.com/2/oauth2/token', ['client_id' => $clientId] + $fields)
            ->throw()->json();

        $tokens['refresh_token'] ??= $fields['refresh_token'] ?? null;

        if (empty($tokens['access_token']) || empty($tokens['refresh_token'])) {
            throw new RuntimeException('Missing X tokens. Reconnect @laravelio with offline access.');
        }

        return $tokens;
    }
}
