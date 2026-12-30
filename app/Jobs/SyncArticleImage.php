<?php

namespace App\Jobs;

use App\Exceptions\UnsplashRequestFailed;
use App\Models\Article;
use App\UnsplashClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class SyncArticleImage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public Article $article)
    {
        //
    }

    public function handle(UnsplashClient $unsplash): void
    {
        if (! $this->article->hero_image_id) {
            return;
        }

        try {
            $photo = $unsplash->findPhoto($this->article->hero_image_id);
        } catch (UnsplashRequestFailed) {
            $this->article->hero_image_id = null;
            $this->article->save();

            return;
        }

        $downloadLocation = $photo['links']['download_location'] ?? null;
        $imageUrl = $photo['urls']['raw'] ?? null;
        $authorName = $photo['user']['name'] ?? null;
        $authorUrl = $photo['user']['links']['html'] ?? null;

        foreach ([$downloadLocation, $imageUrl, $authorName, $authorUrl] as $value) {
            if (! is_string($value) || trim($value) === '') {
                return;
            }
        }

        try {
            $unsplash->downloadPhoto($downloadLocation);
        } catch (UnsplashRequestFailed $exception) {
            report($exception);
        }

        $this->article->hero_image_url = $imageUrl;
        $this->article->hero_image_author_name = $authorName;
        $this->article->hero_image_author_url = $authorUrl;
        $this->article->save();
    }
}
