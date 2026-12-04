<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExternalApiCredential extends Model
{
    protected $table = 'external_api_credentials';

    protected $fillable = [
        'service',
        'access_token',
        'refresh_token',
        'access_token_expires_at',
        'refresh_token_expires_at',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    protected $casts = [
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'access_token_expires_at' => 'datetime',
        'refresh_token_expires_at' => 'datetime',
    ];
}
