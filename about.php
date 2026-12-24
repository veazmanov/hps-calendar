<?php
require __DIR__ . '/lib.php';
page_start('About');
?>
    <header>
        <?php page_header(); ?>
        <h1 class="page-title">About the calendar</h1>
    </header>
    <article class="notice editorial">
        <p>This student-run calendar lists talks, reading groups and workshops beyond the History and Philosophy of Science curriculum at Utrecht University.</p>
        <p>Most events take place in Utrecht. I also include events elsewhere and online that might interest historians and philosophers of science.</p>
        <h2>How events get listed</h2>
        <?php compiled_note(); ?>
        <p>Each morning, an automated updater checks for announcements. It uses Mistral to extract dates, venues and other details. It can miss a change or misread a programme, so please check the organiser’s announcement before travelling.</p>
        <p>If you spot an error, use the correction link on the event. If something is missing, <a href="contributing.php">send me the announcement</a>.</p>
        <h2>Colophon</h2>
        <p>Set in ET Book, the typeface of Edward Tufte’s books. Built with help from Claude Code and Codex.</p>
    </article>
<?php page_end(); ?>
