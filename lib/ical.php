<?php
declare(strict_types=1);

// TEXT values escape \ ; , and newlines (RFC 5545 §3.3.11)
function ical_text(string $s): string
{
    return str_replace(["\\", ';', ',', "\r\n", "\n", "\r"], ["\\\\", '\;', '\,', '\n', '\n', '\n'], $s);
}

// Lines longer than 75 octets are folded onto continuation lines starting with a space
function ical_line(string $line): string
{
    $out = '';
    $max = 75;
    while (strlen($line) > $max) {
        $cut = $max;
        // Don't split a multi-byte UTF-8 character
        while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
            $cut--;
        }
        $out .= substr($line, 0, $cut) . "\r\n ";
        $line = substr($line, $cut);
        $max = 74;   // room for the leading space
    }
    return $out . $line . "\r\n";
}

function ical_utc(DateTimeImmutable $time): string
{
    return $time->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
}

function ical_event(array $ev, string $base, string $uidHost): array
{
    $lines = [];
    $d = $ev['_date'];
    $end = $ev['_end'];
    $url = $base . event_url($ev);

    $lines[] = 'BEGIN:VEVENT';
    $lines[] = 'UID:' . $ev['_id'] . '@' . $uidHost;
    $lines[] = 'DTSTAMP:' . gmdate('Ymd\THis\Z', $ev['_modified']);

    if ($end == $d && $ev['_startTime'] !== null) {
        $lines[] = 'DTSTART:' . ical_utc($ev['_startTime']);
        // Talks without an end time default to 90 minutes.
        $lines[] = $ev['_endTime'] !== null
            ? 'DTEND:' . ical_utc($ev['_endTime'])
            : 'DURATION:PT1H30M';
    } else {
        // Untimed and multi-day events are all-day; DTEND is the day after the last day
        $lines[] = 'DTSTART;VALUE=DATE:' . $d->format('Ymd');
        $lines[] = 'DTEND;VALUE=DATE:' . $end->modify('+1 day')->format('Ymd');
    }

    $lines[] = 'SUMMARY:' . ical_text((string) $ev['title']);

    $place = implode(', ', array_filter([
        trim((string) ($ev['location'] ?? '')),
        trim((string) ($ev['city'] ?? '')),
    ], fn($v) => $v !== ''));
    if ($place !== '') {
        $lines[] = 'LOCATION:' . ical_text($place);
    }

    $desc = [];
    if (!empty($ev['speaker'])) $desc[] = 'Speaker: ' . $ev['speaker'];
    if ($end != $d && !empty($ev['time-start'])) {
        $desc[] = 'Time: ' . time_text($ev);
    }
    if (!empty($ev['reading'])) $desc[] = 'Reading: ' . $ev['reading'];
    if (!empty($ev['description'])) $desc[] = (string) $ev['description'];
    if (!empty($ev['abstract'])) $desc[] = "Abstract:\n" . $ev['abstract'];
    foreach (event_links($ev) as $l) {
        $desc[] = $l['title'] . ': ' . $l['url'];
    }
    $desc[] = 'Details: ' . $url;
    $lines[] = 'DESCRIPTION:' . ical_text(implode("\n\n", $desc));
    $lines[] = 'URL:' . $url;

    $tags = event_tags($ev);
    if ($tags) {
        $lines[] = 'CATEGORIES:' . implode(',', array_map('ical_text', $tags));
    }
    $lines[] = 'END:VEVENT';
    return $lines;
}

function ical_calendar(array $events, string $base, string $uidHost, string $tag, bool $single): string
{
    $name = 'HPS Calendar - Victor Elgersma-Azmanov' . ($tag !== '' ? " ($tag)" : '');
    $lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//HPS Talks Utrecht//hps-calendar//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
    ];
    // A single event is added to an existing calendar, so it needs no feed name or refresh
    if (!$single) {
        array_push($lines,
            'X-WR-CALNAME:' . ical_text($name),
            'X-WR-CALDESC:' . ical_text('Extracurricular talks related to History and Philosophy of Science in Utrecht. Unofficial; always check the details with the organisers.'),
            'X-WR-TIMEZONE:Europe/Amsterdam',
            'REFRESH-INTERVAL;VALUE=DURATION:PT6H',
            'X-PUBLISHED-TTL:PT6H',
        );
    }

    foreach ($events as $ev) {
        array_push($lines, ...ical_event($ev, $base, $uidHost));
    }
    $lines[] = 'END:VCALENDAR';
    return implode('', array_map('ical_line', $lines));
}
