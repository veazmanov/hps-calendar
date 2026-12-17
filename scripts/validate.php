<?php
declare(strict_types=1);

require dirname(__DIR__) . '/lib.php';

[$events, $problems, $error] = load_events($argv[1] ?? dirname(__DIR__) . '/events');
if ($error || !$events) {
    $problems[] = $error ?? 'No valid events found.';
}
foreach ($problems as $problem) {
    fwrite(STDERR, "$problem\n");
}
printf("%d valid events, %d problems\n", count($events), count($problems));
exit($problems ? 1 : 0);
