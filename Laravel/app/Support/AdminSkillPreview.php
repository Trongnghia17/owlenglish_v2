<?php

namespace App\Support;

class AdminSkillPreview
{
    private const CACHE_PREFIX = 'admin_skill_preview:';

    public static function cacheKey(string $token): string
    {
        return self::CACHE_PREFIX . $token;
    }
}
