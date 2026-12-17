<?php
declare(strict_types=1);

function find_event(array $events, string $id): ?array
{
    foreach ($events as $ev) {
        if ($ev['_id'] === $id) {
            return $ev;
        }
    }
    return null;
}

// Events may carry "tags": ["Philosophy of Physics", ...]; ?tag=... filters.
function event_tags(array $ev): array
{
    return $ev['tags'] ?? [];
}

/** Every tag in use, keyed by its lower-case form; the first spelling wins. */
function all_tags(array $events): array
{
    $tags = [];
    foreach ($events as $ev) {
        foreach (event_tags($ev) as $t) {
            $tags[mb_strtolower($t)] ??= $t;
        }
    }
    natcasesort($tags);
    return $tags;
}

function filter_by_tag(array $events, ?string $tag): array
{
    if ($tag === null) {
        return $events;
    }
    return array_values(array_filter($events, fn($ev) => in_array(
        mb_strtolower($tag),
        array_map('mb_strtolower', event_tags($ev)),
        true
    )));
}

function is_past(array $ev, DateTimeImmutable $today): bool
{
    return $ev['_end'] < $today;
}

// Round-trip to reject PHP's automatic rollover of invalid dates and times,
// including the missing hour at the start of Amsterdam summer time.
function event_datetime(string $value, string $format, string $field): DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
    if (!$date || $date->format($format) !== $value) {
        throw new InvalidArgumentException("Invalid $field (expected $format)");
    }
    return $date;
}

function parse_tags(mixed $tags): array
{
    if (!is_array($tags) || array_filter($tags, 'is_string') !== $tags) {
        throw new InvalidArgumentException('tags must be a list of strings');
    }
    return array_values(array_filter(array_map('trim', $tags), fn($tag) => $tag !== ''));
}

function parse_attachments(mixed $attachments): array
{
    if (!is_array($attachments)) {
        throw new InvalidArgumentException('attachments must be a list');
    }
    foreach ($attachments as $i => $link) {
        if (!$link instanceof stdClass || !is_string($link->title ?? '') ||
            !is_string($link->URL ?? $link->url ?? null)) {
            throw new InvalidArgumentException("Invalid attachment at index $i");
        }
        $attachments[$i] = (array) $link;
    }
    return $attachments;
}

function parse_event(string $json, string $id, int $modified): array
{
    $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
    if (!$data instanceof stdClass) {
        throw new InvalidArgumentException('Expected an event object');
    }
    $ev = (array) $data;
    foreach (['date', 'date-end', 'time-start', 'time-end', 'title', 'speaker', 'city',
              'location', 'reading', 'description', 'abstract'] as $field) {
        if (isset($ev[$field]) && (!is_string($ev[$field]) || str_contains($ev[$field], "\0"))) {
            throw new InvalidArgumentException("$field must be text without null bytes");
        }
    }
    if (trim($ev['title'] ?? '') === '') {
        throw new InvalidArgumentException('Missing title');
    }
    $date = event_datetime($ev['date'] ?? '', 'Y-m-d', 'date');
    $end = event_datetime($ev['date-end'] ?? $ev['date'], 'Y-m-d', 'date-end');
    if ($end < $date) {
        throw new InvalidArgumentException('date-end precedes date');
    }
    $startTime = isset($ev['time-start'])
        ? event_datetime($ev['date'] . ' ' . $ev['time-start'], 'Y-m-d H:i', 'time-start') : null;
    $endTime = isset($ev['time-end'])
        ? event_datetime($end->format('Y-m-d') . ' ' . $ev['time-end'], 'Y-m-d H:i', 'time-end') : null;
    if ($endTime && (!$startTime || $endTime <= $startTime)) {
        throw new InvalidArgumentException('time-end requires an earlier start');
    }

    $ev['tags'] = parse_tags($ev['tags'] ?? []);
    $ev['attachments'] = parse_attachments($ev['attachments'] ?? []);
    $ev['_id'] = $id;
    $ev['_modified'] = $modified;
    $ev['_date'] = $date;
    $ev['_end'] = $end;
    $ev['_startTime'] = $startTime;
    $ev['_endTime'] = $endTime;
    $ev['_sort'] = $ev['date'] . ' ' . ($ev['time-start'] ?? '00:00') . ' ' . $id . '.json';
    return $ev;
}

/** @return array{0: array, 1: array, 2: ?string} [events, file problems, directory error] */
function load_events(string $directory = __DIR__ . '/../events'): array
{
    if (!is_dir($directory) || !is_readable($directory)) {
        return [[], [], 'The events/ folder is missing or unreadable.'];
    }
    $events = [];
    $problems = [];
    foreach (glob($directory . '/*.json') ?: [] as $file) {
        $json = @file_get_contents($file);
        if ($json === false) {
            $problems[] = basename($file) . ': cannot read file';
            continue;
        }
        try {
            $events[] = parse_event($json, basename($file, '.json'), @filemtime($file) ?: time());
        } catch (JsonException | InvalidArgumentException $error) {
            $problems[] = basename($file) . ': ' . $error->getMessage();
        }
    }
    usort($events, fn($a, $b) => strcmp($a['_sort'], $b['_sort']));
    return [$events, $problems, null];
}
