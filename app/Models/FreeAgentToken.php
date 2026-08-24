<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FreeAgentToken extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'expires_at' => 'datetime',
        ];
    }

    public static function current(): ?self
    {
        return self::query()->latest('id')->first();
    }

    public function isExpiringSoon(): bool
    {
        return $this->expires_at->subMinutes(2)->isPast();
    }
}
