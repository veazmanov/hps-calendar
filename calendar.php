<?php
declare(strict_types=1);

// iCalendar feed that calendar apps can subscribe to: calendar.php,
// or calendar.php?tag=UPAC for one topic only. Linked from index.php as
// calendar.php/<name>.ics; anything after calendar.php/ is ignored.
// calendar.php?id=<event id> is a single event as a file to download,
// linked from event.php.

require __DIR__ . '/lib.php';
require __DIR__ . '/lib/ical.php';

[$events] = load_events();

$id = query_param('id');
if ($id !== '') {
    $event = find_event($events, $id);
    if ($event === null) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo "This event doesn't exist (any more).\n";
        exit;
    }
    $events = [$event];
}

// Not requested_tag(): an unknown tag must give an empty feed, not every event
$tag = query_param('tag');
$events = filter_by_tag($events, $tag !== '' ? $tag : null);

$base = site_url();
$uidHost = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? SITE_HOST);

header('Content-Type: text/calendar; charset=utf-8');
header($id !== ''
    ? 'Content-Disposition: attachment; filename="' . $id . '.ics"'
    : 'Content-Disposition: inline; filename="hps-talks-utrecht.ics"');
echo ical_calendar($events, $base, $uidHost, $tag, $id !== '');
