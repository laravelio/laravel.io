<?php

namespace App\Console\Commands;

use App\Models\Article;
use App\Notifications\PostArticleToBluesky;
use App\Social\X;
use Illuminate\Console\Command;
use Illuminate\Notifications\AnonymousNotifiable;

final class PostArticleToSocialMedia extends Command
{
    protected $signature = 'lio:post-article-to-social-media';

    protected $description = 'Posts the next eligible article to Bluesky and X';

    public function handle(AnonymousNotifiable $notifiable): void
    {
        try {
            if ($article = Article::nextForSharing()) {
                $notifiable->notify(new PostArticleToBluesky($article));

                $article->markAsShared();
            }
        } finally {
            app(X::class)->publishNextArticle();
        }
    }
}
