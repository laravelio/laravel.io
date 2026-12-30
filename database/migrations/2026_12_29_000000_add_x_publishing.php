<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('type')->unique();
            $table->text('refresh_token');
            $table->timestamps();
        });

        Schema::table('articles', function (Blueprint $table) {
            $table->dateTime('tweeted_at')->nullable()->after('tweet_id');
        });
    }
};
