<?php
declare(strict_types=1);

require __DIR__ . '/lib.php';

[$events, $problems, $error] = load_events();

$allTags = all_tags($events);
$activeTag = requested_tag($allTags);
$events = filter_by_tag($events, $activeTag);

$today = new DateTimeImmutable('today');
// An event stays "upcoming" until its last day has passed
$upcoming = array_values(array_filter($events, fn($ev) => !is_past($ev, $today)));
$past     = array_reverse(array_values(array_filter($events, fn($ev) => is_past($ev, $today))));

page_start('');
?>
    <?php site_header($allTags, $activeTag, $events, $today); ?>

    <p class="empty" id="no-results" hidden>No events match your search.</p>

    <?php if ($error): ?>
        <p class="error"><?= e($error) ?></p>
    <?php elseif (!$upcoming): ?>
        <p class="empty"><?= $activeTag !== null ? 'No upcoming ' . e($activeTag) . ' events at the moment.' : 'No upcoming events at the moment.' ?></p>
    <?php else: ?>
        <div id="upcoming"><?php render_months($upcoming, $today); ?></div>
    <?php endif; ?>

    <?php if ($past): ?>
        <details id="past" class="past">
            <summary>Past events (<?= count($past) ?>)</summary>
            <?php render_months($past, $today, true); ?>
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
