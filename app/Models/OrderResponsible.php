<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderResponsible extends Model
{
    protected $primaryKey = 'channel';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;
    protected $fillable = ['channel', 'user_id'];

    public static function userId(string $channel): ?int
    {
        return static::whereKey($channel)->value('user_id');
    }

    public static function channelFor(User $user): ?string
    {
        return static::where('user_id', $user->id)->value('channel');
    }
}
