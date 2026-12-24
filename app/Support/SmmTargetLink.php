<?php

namespace App\Support;

use App\Models\Product;

class SmmTargetLink
{
    private const DOMAINS = [
        'instagram' => ['instagram.com', 'instagr.am'],
        'facebook' => ['facebook.com', 'fb.com', 'fb.watch', 'fb.me'],
        'youtube' => ['youtube.com', 'youtu.be'],
        'tiktok' => ['tiktok.com'],
        'telegram' => ['t.me', 'telegram.me', 'telegram.dog'],
        'whatsapp' => ['whatsapp.com', 'wa.me'],
        'x-twitter' => ['x.com', 'twitter.com'],
        'snapchat' => ['snapchat.com'],
        'linkedin' => ['linkedin.com', 'lnkd.in'],
    ];

    private const PROFILE_URLS = [
        'instagram' => 'https://www.instagram.com/%s',
        'facebook' => 'https://www.facebook.com/%s',
        'youtube' => 'https://www.youtube.com/@%s',
        'tiktok' => 'https://www.tiktok.com/@%s',
        'telegram' => 'https://t.me/%s',
        'x-twitter' => 'https://x.com/%s',
        'snapchat' => 'https://www.snapchat.com/add/%s',
        'linkedin' => 'https://www.linkedin.com/in/%s',
    ];

    private const PROFILE_GROUPS = [
        'instagram' => ['followers'],
        'facebook' => ['page_followers', 'page_likes'],
        'youtube' => ['subscribers'],
        'tiktok' => ['followers'],
        'telegram' => ['channel_members', 'group_members'],
        'x-twitter' => ['followers'],
        'snapchat' => ['followers'],
        'linkedin' => ['followers'],
    ];

    private const POST_PATTERNS = [
        'instagram' => '#^/(p|reel|reels|tv|stories)/[^/]+#i',
        'youtube' => '#^/(watch|shorts/[^/]+|live/[^/]+|embed/[^/]+)#i',
        'tiktok' => '#^/(@[^/]+/(video|photo)/\d+|t/[^/]+|v/\d+)#i',
        'telegram' => '#^/(c/)?[^/]+/\d+#i',
        'x-twitter' => '#^/[^/]+/status(es)?/\d+#i',
        'whatsapp' => '#^/channel/[^/]+#i',
        'snapchat' => '#^/(spotlight|p|t|discover)/[^/]+#i',
        'linkedin' => '#^/(posts|feed/update|pulse)/[^/]+#i',
    ];

    public static function rules(Product $product): array
    {
        $brand = ServiceCatalogue::brandForProduct($product);
        $group = $brand ? ServiceCatalogue::groupForProduct($product) : null;
        $kind = self::kind($brand, $group);

        return [
            'brand' => $brand,
            'brand_label' => $brand ? ServiceCatalogue::brands()[$brand]['label'] : null,
            'kind' => $kind,
            'domains' => $brand ? self::DOMAINS[$brand] : [],
            'allows_username' => $kind === 'profile' && isset(self::PROFILE_URLS[$brand]),
            'placeholder' => self::placeholder($brand, $group, $kind),
        ];
    }

    /**
     * @return array{0: ?string, 1: ?string} [normalized link, error message]
     */
    public static function check(Product $product, ?string $input): array
    {
        $value = trim((string) $input);
        $rules = self::rules($product);
        $brand = $rules['brand'];
        $label = $rules['brand_label'] ?? 'social media';

        if ($value === '') {
            return [null, 'Enter the target link or username for this service.'];
        }

        if (mb_strlen($value) > 2048 || preg_match('/\s/', $value)) {
            return [null, 'Enter a single link or username without spaces.'];
        }

        if (preg_match('/^@?([A-Za-z0-9._-]{2,64})$/', $value, $m) && ! str_contains($m[1], '..')) {
            $looksLikeDomain = ! str_starts_with($value, '@') && preg_match('/\.[a-z]{2,}$/i', $m[1])
                && ($brand ? self::hostMatches(strtolower($m[1]), self::DOMAINS[$brand]) || ! $rules['allows_username'] : true);

            if (! $looksLikeDomain) {
                if ($rules['allows_username']) {
                    return [sprintf(self::PROFILE_URLS[$brand], $m[1]), null];
                }

                return [null, $rules['kind'] === 'profile' || ! $brand
                    ? "Enter the full {$label} link, starting with https://."
                    : "This service needs the full link to the {$label} post or video, not a username."];
            }
        }

        $url = preg_match('#^[a-z][a-z0-9+.-]*://#i', $value) ? $value : 'https://'.$value;
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || ! str_contains($host, '.') || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return [null, "Enter a valid {$label} link or username."];
        }

        if (! $brand) {
            return [$url, null];
        }

        if (! self::hostMatches($host, self::DOMAINS[$brand])) {
            return [null, "This is a {$label} service. Enter a {$label} link (".implode(', ', self::DOMAINS[$brand]).').'];
        }

        $path = '/'.trim((string) ($parts['path'] ?? ''), '/');
        if ($path === '/' && ! in_array($host, ['youtu.be', 'fb.watch'], true)) {
            return [null, "Enter the full {$label} link, including the profile, page or post."];
        }

        if ($brand === 'whatsapp') {
            $group = ServiceCatalogue::groupForProduct($product);
            if ($group === 'group_members' && ! self::hostMatches($host, ['chat.whatsapp.com'])) {
                return [null, 'Enter a WhatsApp group invite link (https://chat.whatsapp.com/...).'];
            }
            if ($group !== 'group_members' && ! preg_match(self::POST_PATTERNS['whatsapp'], $path)) {
                return [null, 'Enter a WhatsApp channel link (https://whatsapp.com/channel/...).'];
            }

            return [$url, null];
        }

        if ($rules['kind'] === 'post' && isset(self::POST_PATTERNS[$brand]) && ! self::isShortLink($host)) {
            $target = $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
            if (! preg_match(self::POST_PATTERNS[$brand], $target) || ($brand === 'youtube' && $host !== 'youtu.be' && str_starts_with($path, '/watch') && ! preg_match('/(^|&)v=[^&]+/', (string) ($parts['query'] ?? '')))) {
                return [null, "This service needs the link to a {$label} post or video, not a profile."];
            }
        }

        return [$url, null];
    }

    /** Plain-language requirements shown to the customer before ordering. */
    public static function requirements(Product $product): array
    {
        $rules = self::rules($product);

        $items = match ($rules['kind']) {
            'profile' => ['Your account, page or channel must be public.', 'Do not change your username until the order is completed.'],
            'post' => ['The post, video or reel must be public.', 'Do not delete or archive it until the order is completed.'],
            'channel' => ['The channel must be public. Use the channel link (whatsapp.com/channel/…).'],
            'group' => ['Use a valid group invite link (chat.whatsapp.com/…) that has not expired.'],
            default => ['The link must be public and correct.'],
        };
        $items[] = 'Do not place a second order for the same link until this one is completed.';

        return $items;
    }

    private static function kind(?string $brand, ?string $group): string
    {
        if (! $brand || ! $group) {
            return 'any';
        }

        if ($brand === 'whatsapp') {
            return $group === 'group_members' ? 'group' : 'channel';
        }

        return in_array($group, self::PROFILE_GROUPS[$brand] ?? [], true) ? 'profile' : 'post';
    }

    private static function placeholder(?string $brand, ?string $group, string $kind): string
    {
        return match (true) {
            $brand === 'whatsapp' && $kind === 'group' => 'https://chat.whatsapp.com/...',
            $brand === 'whatsapp' => 'https://whatsapp.com/channel/...',
            $kind === 'profile' && $brand === 'tiktok' => '@username or https://www.tiktok.com/@username',
            $kind === 'profile' && $brand === 'telegram' => '@channel or https://t.me/channel',
            $kind === 'profile' && $brand === 'youtube' => '@channel or https://www.youtube.com/@channel',
            $kind === 'profile' && $brand === 'x-twitter' => '@username or https://x.com/username',
            $kind === 'profile' && $brand === 'instagram' => '@username or https://www.instagram.com/username',
            $kind === 'profile' && $brand === 'facebook' => 'https://www.facebook.com/yourpage',
            $kind === 'profile' && $brand === 'snapchat' => '@username or https://www.snapchat.com/add/username',
            $kind === 'post' && $brand === 'snapchat' => 'https://www.snapchat.com/spotlight/...',
            $kind === 'profile' && $brand === 'linkedin' => 'https://www.linkedin.com/in/username or /company/name',
            $kind === 'post' && $brand === 'linkedin' => 'https://www.linkedin.com/posts/...',
            $kind === 'post' && $brand === 'tiktok' => 'https://www.tiktok.com/@user/video/...',
            $kind === 'post' && $brand === 'instagram' => 'https://www.instagram.com/p/...',
            $kind === 'post' && $brand === 'youtube' => 'https://www.youtube.com/watch?v=...',
            $kind === 'post' && $brand === 'x-twitter' => 'https://x.com/user/status/...',
            $kind === 'post' && $brand === 'telegram' => 'https://t.me/channel/123',
            $kind === 'post' && $brand === 'facebook' => 'https://www.facebook.com/.../posts/...',
            default => 'https://...',
        };
    }

    private static function hostMatches(string $host, array $domains): bool
    {
        foreach ($domains as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }

    private static function isShortLink(string $host): bool
    {
        return in_array($host, ['vm.tiktok.com', 'vt.tiktok.com', 'youtu.be', 'fb.watch', 'fb.me'], true);
    }
}
