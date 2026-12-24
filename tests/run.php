<?php
declare(strict_types=1);

require dirname(__DIR__) . '/lib.php';
require dirname(__DIR__) . '/lib/ical.php';

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function fixture(array $fields): array
{
    $data = $fields + ['date' => '2026-01-15', 'title' => 'Time, space'];
    return parse_event(json_encode($data, JSON_THROW_ON_ERROR), 'test', 12345);
}

foreach ([
    ['date' => '2026-02-29'], ['date-end' => '2026-02-30'],
    ['date-end' => '2026-01-14'], ['title' => '  '], ['speaker' => []],
    ['time-start' => '24:00'], ['time-end' => '11:00'],
    ['time-start' => '11:00', 'time-end' => '10:00'],
    ['date' => '2026-03-29', 'time-start' => '02:30'],
    ['tags' => [1]], ['attachments' => [['URL' => []]]],
] as $bad) {
    try {
        fixture($bad);
        throw new RuntimeException('Accepted invalid event ' . json_encode($bad));
    } catch (InvalidArgumentException $expected) {
    }
}

$winter = fixture(['time-start' => '10:00', 'tags' => ['UPAC']]);
$summer = fixture(['date' => '2026-07-01', 'time-start' => '10:00', 'time-end' => '11:00']);
$conference = fixture(['date-end' => '2026-01-17', 'time-start' => '10:00']);
$events = [$winter, $summer, $conference];
check(filter_by_tag($events, 'upac') === [$winter], 'Case-insensitive filter');
check(filter_by_tag($events, 'unknown') === [], 'Unknown feed tag');
check(!is_past($conference, $conference['_end']), 'Inclusive last day');
check(is_past($conference, $conference['_end']->modify('+1 day')), 'Finished conference');

$thursday = $winter['_date'];
$sunday = $thursday->modify('+3 days');
$monday = $thursday->modify('+4 days');
check(badge($thursday, $thursday, $thursday) === 'Today', 'Today label');
check(badge($thursday, $sunday, $sunday) === 'Ongoing', 'Last day of an ongoing event');
check(badge($sunday, $sunday, $thursday) === 'This week', 'Sunday belongs to this week');
check(badge($monday, $monday, $thursday) === null, 'Monday starts the next week');
check(badge($monday, $monday, $sunday) === 'Tomorrow', 'Tomorrow across a week boundary');
check(city_filter($winter) === 'Utrecht', 'Unspecified location grouped with Utrecht');
check(city_filter(['city' => ' Online ']) === 'Online', 'Online location');
check(correction_url($winter) === 'correction.php?id=test', 'Correction links identify the event');

$feed = ical_calendar($events, 'https://example.org/', 'example.org', '', false);
foreach ([
    "DTSTART:20260115T090000Z\r\nDURATION:PT1H30M",
    "DTSTART:20260701T080000Z\r\nDTEND:20260701T090000Z",
    "DTSTART;VALUE=DATE:20260115\r\nDTEND;VALUE=DATE:20260118",
    'SUMMARY:Time\\, space', 'X-WR-CALNAME:', 'DTSTAMP:19700101T032545Z',
] as $expected) {
    check(str_contains($feed, $expected), "Missing calendar data: $expected");
}
$single = ical_calendar([$winter], 'https://example.org/', 'example.org', '', true);
check(!str_contains($single, 'X-WR-CALNAME'), 'Single download has a feed name');
$text = 'SUMMARY:' . str_repeat('é🪐', 55);
$folded = ical_line($text);
foreach (explode("\r\n", $folded) as $line) {
    check(strlen($line) <= 75 && mb_check_encoding($line, 'UTF-8'), 'Invalid folded line');
}
check(str_replace("\r\n ", '', $folded) === $text . "\r\n", 'Unfolding lost data');
echo "Event and calendar checks passed.\n";
