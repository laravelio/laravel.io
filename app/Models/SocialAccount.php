<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class SocialAccount extends Model
{
    protected $fillable = ['type', 'refresh_token'];

    protected $hidden = ['refresh_token'];

    protected function casts(): array
    {
        return ['refresh_token' => 'encrypted'];
    }
}
