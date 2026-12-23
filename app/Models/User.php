<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'openid',
        'unionid',
        'nickname',
        'avatar',
        'total_days',
    ];

    protected function casts(): array
    {
        return [
            'total_days' => 'integer',
        ];
    }

    protected $hidden = [
        'unionid',
        'remember_token',
    ];

    public static function defaultNicknameFor(?int $id): string
    {
        return '云朵旅人'.str_pad((string) ($id ?? 0), 6, '0', STR_PAD_LEFT);
    }

    public function resolvedNickname(): string
    {
        return $this->nickname ?: self::defaultNicknameFor($this->id);
    }

    public function clouds(): HasMany
    {
        return $this->hasMany(Cloud::class);
    }

    public function getJWTIdentifier(): mixed
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims(): array
    {
        return [];
    }
}
