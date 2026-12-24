<?php
require __DIR__ . '/lib.php';

$event = null;
if ($id = query_param('id')) {
    [$events] = load_events();
    $event = find_event($events, $id);
}
$subject = 'HPS calendar correction';
if ($event) {
    $label = $event['title'] . ' (' . date_range_text($event['_date'], $event['_end']) . ')';
    $subject .= ' — ' . preg_replace('/[\r\n]+/', ' ', $label);
}
page_start('Suggest a correction');
?>
    <header>
        <?php page_header(); ?>
        <h1 class="page-title">Suggest a correction</h1>
    </header>
    <div class="notice">
        <?php if ($event): ?>
            <p>For <a href="<?= e(event_url($event)) ?>"><?= e($label) ?></a></p>
        <?php else: ?>
            <p>Please include the event title and date so I can find the listing.</p>
        <?php endif; ?>
        <p>Email <a href="mailto:victor@vjbe.net?subject=<?= rawurlencode($subject) ?>">victor@vjbe.net</a> with the correct details and, if available, a link to the announcement.</p>
    </div>
<?php page_end(); ?>
