<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

[$events, $problems, $error] = load_events();

$allTags = all_tags($events);
$activeTag = requested_tag($allTags);
$cities = [];
foreach ($events as $event) {
    $city = city_filter($event);
    $cities[mb_strtolower($city)] = $city;
}
natcasesort($cities);
$activeCity = $cities[mb_strtolower(query_param('city'))] ?? null;
$events = filter_by_tag($events, $activeTag);
if ($activeCity !== null) {
    $events = array_filter($events, fn($ev) => mb_strtolower(city_filter($ev)) === mb_strtolower($activeCity));
}

$today = new DateTimeImmutable('today');
// An event stays "upcoming" until its last day has passed
$upcoming = array_values(array_filter($events, fn($ev) => !is_past($ev, $today)));
$past     = array_reverse(array_values(array_filter($events, fn($ev) => is_past($ev, $today))));

page_start('');
?>
    <?php site_header(['tag' => $allTags, 'city' => $cities], ['tag' => $activeTag, 'city' => $activeCity], $events, $today); ?>

    <p class="empty" id="no-results" hidden>No events match your search.</p>

    <?php if ($error): ?>
        <p class="error"><?= e($error) ?></p>
    <?php elseif (!$upcoming): ?>
        <p class="empty" id="no-upcoming"><?= $activeCity || $activeTag ? 'No upcoming events match these filters.' : 'No upcoming events at the moment.' ?></p>
    <?php else: ?>
        <div id="upcoming"><?php render_months($upcoming, $today); ?></div>
    <?php endif; ?>

    <?php if ($past): ?>
        <details id="past" class="past">
            <summary>Past events (<span><?= count($past) ?></span>)</summary>
            <?php
            $years = [];
            foreach ($past as $ev) $years[$ev['_date']->format('Y')][] = $ev;
            foreach ($years as $year => $entries): ?>
                <details class="year" id="year-<?= $year ?>">
                    <summary><?= $year ?> (<span><?= count($entries) ?></span>)</summary>
                    <?php render_months($entries, $today, true); ?>
                </details>
            <?php endforeach; ?>
        </details>
    <?php endif; ?>

    <?php if ($problems): ?>
        <details class="problems">
            <summary><?= count($problems) ?> event file<?= count($problems) === 1 ? '' : 's' ?> could not be shown</summary>
            <ul>
                <?php foreach ($problems as $p): ?><li><?= e($p) ?></li><?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>

<script src="js/calendar.js?v=<?= filemtime(__DIR__ . '/js/calendar.js') ?>"></script>
<?php page_end(); ?>
