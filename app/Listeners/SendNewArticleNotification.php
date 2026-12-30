<?php

namespace App\Listeners;

use App\Events\ArticleWasSubmitted;
use App\Notifications\ArticleSubmitted;
use App\Services\ReviewArticle;
use Illuminate\Notifications\AnonymousNotifiable;

final class SendNewArticleNotification
{
    public function __construct(private AnonymousNotifiable $notifiable, private ReviewArticle $reviewer) {}

    public function handle(ArticleWasSubmitted $event): void
    {
        $article = $event->article;

        if ($article->isNotSubmitted() || $article->isDeclined()) {
            return;
        }

        if ($article->isAwaitingApproval() && ! $this->reviewer->allowsManualReview($article)) {
            return;
        }

        $this->notifiable->notify(new ArticleSubmitted($article));
    }
}
