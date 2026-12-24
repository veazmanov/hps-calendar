<?php
declare(strict_types=1);

/**
 * Everything about an event except its title: when and where, speaker,
 * reading, description, abstract, links and tags. Shown when a row on the overview is
 * opened, and on the event's own page.
 */
function event_details(array $ev): void
{
    $time = time_text($ev);
    $links = event_links($ev);
    $tags = event_tags($ev); ?>
    <p class="meta">
        <time datetime="<?= e($ev['_date']->format('Y-m-d') . (!empty($ev['time-start']) ? 'T' . $ev['time-start'] : '')) ?>"><?= e(date_range_text($ev['_date'], $ev['_end'])) ?><?= $time !== '' ? ', ' . e($time) : '' ?></time>
        <?php if (!empty($ev['location'])): ?><br><?= e($ev['location']) ?><?php endif; ?>
        <?php if ($away = away_city($ev)): ?><?= !empty($ev['location']) ? ', ' : '<br>' ?><?= e($away) ?><?php endif; ?>
    </p>
    <?php if (!empty($ev['speaker'])): ?><p class="speaker"><?= e($ev['speaker']) ?></p><?php endif; ?>
    <?php if (!empty($ev['reading'])): ?><p class="reading">Reading: <em><?= e($ev['reading']) ?></em></p><?php endif; ?>
    <?php if (!empty($ev['description'])): ?><p class="desc"><?= nl2br(e($ev['description'])) ?></p><?php endif; ?>
    <?php if (!empty($ev['abstract'])): ?>
        <h2 class="abstract-title">Abstract</h2>
        <p class="abstract"><?= nl2br(e($ev['abstract'])) ?></p>
    <?php endif; ?>
    <?php if ($links): ?>
        <p class="links">
            <?php foreach ($links as $i => $l): ?><?= $i ? ' · ' : '' ?><a href="<?= e($l['url']) ?>" target="_blank" rel="noopener"><?= e($l['title']) ?> ↗</a><?php endforeach; ?>
        </p>
    <?php endif; ?>
    <?php if ($tags): ?>
        <?php // Each tag links to the overview filtered on that topic ?>
        <p class="tags">
            <?php foreach ($tags as $t): ?>
                <?= tag_link($t) ?>
            <?php endforeach; ?>
        </p>
    <?php endif;
}

/** The event's own page (event.php). */
function render_event(array $ev, bool $isPast): void
{ ?>
    <article class="event single" id="<?= e($ev['_id']) ?>">
        <?php if ($isPast): ?><p class="note">Past event</p><?php endif; ?>
        <h1><?= e($ev['title']) ?></h1>
        <?php event_details($ev); ?>
    </article>
    <?php
}

// Everything a visitor might search for, lower-cased, for the search bar.
// The overview only shows a summary, but search still covers the full text.
function event_haystack(array $ev): string
{
    return mb_strtolower(implode(' ', array_filter([
        $ev['title'] ?? '', $ev['speaker'] ?? '', $ev['location'] ?? '', $ev['city'] ?? '',
        $ev['reading'] ?? '', $ev['description'] ?? '', $ev['abstract'] ?? '',
        implode(' ', event_tags($ev)), date_range_text($ev['_date'], $ev['_end']),
    ], 'is_string')));
}

/**
 * Overview listing: a heading per month and one line per event (date, time,
 * title). Clicking a line opens the rest (event_details). Past events are
 * listed newest first, so their months run backwards.
 */
function render_months(array $events, DateTimeImmutable $today, bool $isPast = false): void
{
    $byMonth = [];
    foreach ($events as $ev) {
        $byMonth[$ev['_date']->format('Y-m')][] = $ev;
    }
    foreach ($byMonth as $key => $list): ?>
        <section class="month" id="<?= $isPast ? 'past-' : 'm-' ?><?= e($key) ?>">
            <h2><?= e($list[0]['_date']->format('F Y')) ?></h2>
            <?php $prevDay = null;
            foreach ($list as $ev) {
                $day = $ev['_date']->format('Y-m-d');
                render_event_row($ev, $today, $isPast, $day === $prevDay);
                $prevDay = $day;
            } ?>
        </section>
    <?php endforeach;
}

function render_event_row(array $ev, DateTimeImmutable $today, bool $isPast, bool $sameDay): void
{
    $d = $ev['_date'];
    $end = $ev['_end'];
    $when = $isPast ? null : badge($d, $end, $today);
    $notes = array_filter([
        $end != $d ? 'until ' . $end->format('D j M') : null,
        away_city($ev),
    ]); ?>
    <details class="event" id="<?= e($ev['_id']) ?>" data-day="<?= e($d->format('Y-m-d')) ?>" data-search="<?= e(event_haystack($ev)) ?>">
        <summary>
            <span class="day<?= $sameDay ? ' same-day' : '' ?>"><?= e($d->format('D j')) ?></span>
            <span class="time"><?= e((string) ($ev['time-start'] ?? '')) ?></span>
            <span class="title"><?php if ($when): ?><strong class="when"><?= e($when) ?></strong> <?php endif; ?><?= e($ev['title']) ?><?php foreach ($notes as $n): ?> <span class="note"><?= e($n) ?></span><?php endforeach; ?></span>
            <span class="row-tags"><?php foreach (event_tags($ev) as $t): ?><?= tag_link($t) ?><?php endforeach; ?></span>
        </summary>
        <div class="more">
            <?php event_details($ev); ?>
            <p class="permalink"><a href="<?= e(event_url($ev)) ?>">Event page →</a> · <a href="<?= e(correction_url($ev)) ?>">Suggest a correction</a></p>
        </div>
    </details>
    <?php
}
