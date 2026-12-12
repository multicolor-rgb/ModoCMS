<?php
declare(strict_types=1);

namespace Core;

/**
 * Single source of truth for a document's public path.
 *
 * Redirects, the sitemap and canonical URLs must agree. The language prefix is
 * omitted for the default language and added only for translated documents.
 */
final class PageUrl
{
    /** @param array<int,array<string,mixed>> $lookup */
    public static function path(array $page, array $lookup): string
    {
        $segments = [];

        if (($page['type'] ?? '') === 'post') {
            $segments[] = Router::getPostsPageSlug();
            $segments[] = (string) ($page['slug'] ?? '');
        } else {
            $current = (int) ($page['id'] ?? 0);
            $visited = [];
            $guard = 0;
            while ($current > 0 && isset($lookup[$current]) && !isset($visited[$current]) && $guard++ < 100) {
                $visited[$current] = true;
                $slug = (string) ($lookup[$current]['slug'] ?? '');
                if ($slug !== '' && $slug !== 'home') {
                    array_unshift($segments, $slug);
                }
                $current = (int) ($lookup[$current]['parent_id'] ?? 0);
            }
        }

        $prefix = '';
        $lang = (string) ($page['lang'] ?? '');
        if (Router::getOption('multilingual_frontend', '0') === '1'
            && $lang !== ''
            && $lang !== I18n::getDefaultLocale()) {
            $prefix = rawurlencode($lang);
        }

        $path = trim($prefix . '/' . implode('/', array_map('rawurlencode', $segments)), '/');
        return $path === '' ? '/' : '/' . $path;
    }

    /** @param array<int,array<string,mixed>> $lookup */
    public static function absolute(array $page, array $lookup): string
    {
        return rtrim(Router::getSiteUrl(), '/') . self::path($page, $lookup);
    }
}
