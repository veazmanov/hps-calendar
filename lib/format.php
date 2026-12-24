<?php
declare(strict_types=1);

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function safe_url(?string $url): ?string
{
    $url = trim((string) $url);
    return preg_match('#^https?://#i', $url) ? $url : null;
}

/** The trimmed ?name=... value, or '' if it is missing or not a string (e.g. ?name[]=...). */
function query_param(string $name): string
{
    return isset($_GET[$name]) && is_string($_GET[$name]) ? trim($_GET[$name]) : '';
}

function event_url(array $ev): string
{
    return 'event.php?id=' . rawurlencode($ev['_id']);
}

function tag_url(?string $tag): string
{
    return $tag === null ? './' : './?tag=' . urlencode($tag);
}

/** A tag that links to the overview filtered on that topic. */
function tag_link(string $tag): string
{
    return '<a class="tag" href="' . e(tag_url($tag)) . '" title="Show only ' . e($tag) . ' talks">' . e($tag) . '</a>';
}

/** The tag asked for with ?tag=..., in its usual spelling, or null if there is no such tag. */
function requested_tag(array $allTags): ?string
{
    return $allTags[mb_strtolower(query_param('tag'))] ?? null;
}

/** Absolute URL of a page on this site, e.g. site_url('event.php?id=...'). */
function site_url(string $path = ''): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? SITE_HOST)
        . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/') . '/' . $path;
}

/**
 * Address of the calendar feed (calendar.php), without the scheme, so it can
 * be prefixed with https: or webcal: (which opens the calendar app).
 * The trailing file name is ignored by calendar.php, but Thunderbird uses it
 * as the calendar's default name (it ignores X-WR-CALNAME).
 */
function feed_url(?string $tag): string
{
    return '//' . ($_SERVER['HTTP_HOST'] ?? SITE_HOST)
        . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/')
        . '/calendar.php/hps-talks-utrecht.ics'
        . ($tag !== null ? '?tag=' . urlencode($tag) : '');
}

function badge(DateTimeImmutable $date, DateTimeImmutable $end, DateTimeImmutable $today): ?string
{
    $days = (int) $today->diff($date)->format('%r%a');
    return match (true) {
        $days < 0 && $end >= $today => 'Ongoing',
        $days === 0 => 'Today',
        $days === 1 => 'Tomorrow',
        $days > 1 && $date->format('o-W') === $today->format('o-W') => 'This week',
        default => null,
    };
}

/**
 * Human-readable date line, e.g.
 *   "Friday 25 September 2026"
 *   "Wednesday 25 – Friday 27 August 2027"
 *   "Wednesday 30 September – Friday 2 October 2026"
 *   "Wednesday 30 December 2026 – Friday 1 January 2027"
 */
function date_range_text(DateTimeImmutable $d, DateTimeImmutable $end): string
{
    if ($d == $end) {
        return $d->format('l j F Y');
    }
    if ($d->format('Y') !== $end->format('Y')) {
        return $d->format('l j F Y') . ' – ' . $end->format('l j F Y');
    }
    if ($d->format('m') !== $end->format('m')) {
        return $d->format('l j F') . ' – ' . $end->format('l j F Y');
    }
    return $d->format('l j') . ' – ' . $end->format('l j F Y');
}

/** "Amsterdam" for an event outside Utrecht, otherwise null. */
function away_city(array $ev): ?string
{
    $city = trim((string) ($ev['city'] ?? ''));
    return ($city !== '' && mb_strtolower($city) !== 'utrecht') ? $city : null;
}

function time_text(array $ev): string
{
    return trim(($ev['time-start'] ?? '') . (!empty($ev['time-end']) ? '–' . $ev['time-end'] : ''));
}

/** The event's "attachments" with a usable http(s) URL, as ['title' => ..., 'url' => ...]. */
function event_links(array $ev): array
{
    $links = [];
    foreach ((array) ($ev['attachments'] ?? []) as $att) {
        $url = safe_url($att['URL'] ?? $att['url'] ?? null);
        if ($url) {
            $links[] = ['title' => $att['title'] ?? 'Link', 'url' => $url];
        }
    }
    return $links;
}

function city_filter(array $event): string
{
    return away_city($event) ?? 'Utrecht';
}

function correction_url(array $event): string
{
    return 'correction.php?id=' . rawurlencode($event['_id']);
}
