<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateSocialShareImage;
use App\Models\Article;

class SocialImageController extends Controller
{
    public function __invoke(Article $article)
    {
        abort_unless($article->isPublished(), 404);

        return $this->dispatchSync(new GenerateSocialShareImage($article));
    }
}
