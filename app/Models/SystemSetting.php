<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    protected $table = 'system_settings';

    protected $guarded = [];

    public static function publicContacts(): array
    {
        $defaults = config('public');

        return array_replace($defaults, static::whereIn('key', array_keys($defaults))->pluck('value', 'key')->all());
    }
}
