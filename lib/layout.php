<?php
declare(strict_types=1);

/** Stylesheet, body font and the saved light/dark choice; goes in every <head>. */
function head_assets(): void
{ ?>
    <script>try { var t = localStorage.getItem('hps-theme'); if (t === 'light' || t === 'dark') document.documentElement.dataset.theme = t; } catch (e) {}</script>
    <link rel="preload" href="fonts/et-book-roman-line-figures.woff" as="font" type="font/woff" crossorigin>
    <?php /* ?v= changes whenever style.css changes, so browsers never use a stale copy */ ?>
    <link rel="stylesheet" href="style.css?v=<?= @filemtime(dirname(__DIR__) . '/style.css') ?: 1 ?>">
    <?php
}

/**
 * Everything up to and including <main>. $title gets the site name appended
 * ("About · What's Happening??"); '' gives just the site name.
 * $extraHead is raw HTML for the <head>, e.g. meta tags.
 */
function page_start(string $title, string $extraHead = ''): void
{ ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $title !== '' ? e($title) . ' · ' : '' ?>What's Happening??</title>
    <?= $extraHead !== '' ? $extraHead . "\n" : '' ?>
    <?php head_assets(); ?>
</head>
<body id="top">
<main>
    <?php
}

function page_end(): void
{ ?>
</main>
<footer>
    <nav aria-label="Footer">
        <a href="subscribe.php">Subscribe</a>
        <a href="contributing.php">Submit a talk</a>
        <a href="correction.php">Suggest a correction</a>
        <a href="about.php">About</a>
        <a class="to-top" href="#top">Back to top ↑</a>
    </nav>
    <p><em>An unofficial calendar of History and Philosophy of Science events, maintained by Victor Azmanov.</em></p>
    <p class="credits">
        <span class="contact"><a href="mailto:victor@vjbe.net">Email</a> ·
            <a href="https://github.com/veazmanov/hps-calendar">Source code</a></span>
        <?php if ($date = compiled_date()): ?><span class="updated">Last updated <?= e($date) ?></span><?php endif; ?>
    </p>
</footer>
</body>
</html>
<?php
}

/**
 * Light/dark toggle. The page follows the system setting until the visitor
 * picks the other theme, which is kept in <html data-theme> and localStorage
 * (read back in head_assets()); picking the system's own theme again forgets
 * the choice.
 */
function theme_toggle(): void
{ ?>
    <button type="button" class="theme-toggle" id="theme-toggle" hidden>
        <svg class="theme-icon-dark" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/></svg>
        <svg class="theme-icon-light" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="1.6"/><path stroke="currentColor" stroke-width="1.6" stroke-linecap="round" d="M12 2.5v2.5M12 19v2.5M2.5 12H5M19 12h2.5M5.3 5.3l1.8 1.8M16.9 16.9l1.8 1.8M5.3 18.7l1.8-1.8M16.9 7.1l1.8-1.8"/></svg>
    </button>
    <script>
    (function () {
        var button = document.getElementById('theme-toggle');
        var root = document.documentElement;
        var system = window.matchMedia('(prefers-color-scheme: dark)');
        function current() { return root.dataset.theme || (system.matches ? 'dark' : 'light'); }
        function label() {
            var next = current() === 'dark' ? 'light' : 'dark';
            button.setAttribute('aria-label', 'Switch to ' + next + ' mode');
            button.title = 'Switch to ' + next + ' mode';
        }
        button.addEventListener('click', function () {
            var next = current() === 'dark' ? 'light' : 'dark';
            try {
                if (next === (system.matches ? 'dark' : 'light')) {
                    delete root.dataset.theme;
                    localStorage.removeItem('hps-theme');
                } else {
                    root.dataset.theme = next;
                    localStorage.setItem('hps-theme', next);
                }
            } catch (e) {
                root.dataset.theme = next;
            }
            label();
        });
        system.addEventListener('change', label);
        label();
        button.hidden = false;
    })();
    </script>
    <?php
}

/** Header of a sub-page: back link and theme toggle. */
function page_header(string $backHref = './', string $backLabel = '← All talks'): void
{ ?>
    <div class="top-row">
        <a class="back" href="<?= e($backHref) ?>"><?= e($backLabel) ?></a>
        <?php theme_toggle(); ?>
    </div>
    <?php
}

/** What deploy.sh recorded in site-info.json: deploy time, number of e-mails read, sources; or null. */
function site_info(): ?array
{
    $info = json_decode((string) @file_get_contents(dirname(__DIR__) . '/site-info.json'), true);
    return is_array($info) ? $info : null;
}

/** The deploy date from site-info.json as "2 November 2026", or null. */
function compiled_date(): ?string
{
    $u = DateTimeImmutable::createFromFormat('Y-m-d H:i', (string) (site_info()['updated'] ?? ''));
    return $u ? $u->format('j F Y') : null;
}

/** About page sources from the latest deployment. */
function compiled_note(): void
{
    $info = site_info();
    if ($info === null) return;
    $n = (int) ($info['emails'] ?? 0);
    $links = array_map(
        fn($s) => '<a href="' . e($s['url']) . '" target="_blank" rel="noopener">' . e($s['name']) . '</a>',
        $info['sources'] ?? []
    );
    $last = array_pop($links);
    $sites = $links ? implode(', ', $links) . ' and ' . $last : (string) $last;
    ?>
    <p>The calendar draws on <?= $n ?> email<?= $n === 1 ? '' : 's' ?><?php if ($sites !== ''): ?>
        and listings from <?= $sites ?><?php endif; ?>.</p>
    <?php
}

/**
 * This month as `cal` prints it, today in reverse video. Days with an event
 * are underlined and link to the (first) event that day.
 */
function mini_cal(array $events, DateTimeImmutable $today): void
{
    $first = $today->modify('first day of this month');
    $last = $today->modify('last day of this month');
    $byDay = [];
    foreach ($events as $ev) {
        for ($d = max($ev['_date'], $first); $d <= min($ev['_end'], $last); $d = $d->modify('+1 day')) {
            $byDay[(int) $d->format('j')][] = $ev;
        }
    }
    $title = $first->format('F Y');
    $todayN = (int) $today->format('j');
    $lines = [str_repeat(' ', intdiv(20 - strlen($title), 2)) . $title, 'Su Mo Tu We Th Fr Sa'];
    $cells = array_fill(0, (int) $first->format('w'), '  ');
    for ($d = 1, $n = (int) $last->format('j'); $d <= $n; $d++) {
        $cell = (string) $d;
        if (isset($byDay[$d])) {
            $titles = implode("\n", array_map(fn($ev) => $ev['title'], $byDay[$d]));
            $cell = '<a href="#' . e($byDay[$d][0]['_id']) . '" title="' . e($titles) . '" tabindex="-1">' . $cell . '</a>';
        }
        if ($d === $todayN) $cell = '<span class="today">' . $cell . '</span>';
        // Padded outside the tags, so the underline and highlight cover only the digits
        $cells[] = ($d < 10 ? ' ' : '') . $cell;
    }
    foreach (array_chunk($cells, 7) as $week) $lines[] = implode(' ', $week);
    // A shortcut for the eye; the list below is what a screen reader gets
    echo '<pre class="mini-cal" aria-hidden="true">' . implode("\n", $lines) . '</pre>';
}

/** Overview header: title, links, search box and the Filters menu with the topics. */
function site_header(array $filters, array $active, array $events, DateTimeImmutable $today): void
{
    $count = count(array_filter($active, 'is_string'));
    ?>
    <header>
        <?php mini_cal($events, $today); ?>
        <div class="top-row">
            <h1>What's Happening??</h1>
            <div class="icon-buttons">
                <?php // The browser's print dialog, which can also save as PDF ?>
                <button type="button" class="print" onclick="window.print()" aria-label="Print this page" title="Print this page">
                    <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><g fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M7 8V3h10v5"/><path d="M7 17H4.5a1.5 1.5 0 0 1-1.5-1.5v-6A1.5 1.5 0 0 1 4.5 8h15A1.5 1.5 0 0 1 21 9.5v6a1.5 1.5 0 0 1-1.5 1.5H17"/><rect x="7" y="13" width="10" height="8"/></g></svg>
                </button>
                <?php theme_toggle(); ?>
            </div>
        </div>
        <p class="intro">Talks, seminars and workshops for historians and philosophers of science in Utrecht and beyond.</p>
        <p class="nav"><a href="subscribe.php">Subscribe to the calendar</a> · <a href="contributing.php">Submit a talk</a></p>
        <div class="tools">
            <input id="q" type="search" aria-label="Search events" placeholder="Search events…" autocomplete="off" hidden>
            <button type="button" class="filter-toggle" id="filter-toggle" aria-controls="filter-panel"
                aria-expanded="<?= $count ? 'true' : 'false' ?>">
                Filters<?php if ($count): ?><span class="filter-badge"><?= $count ?></span><?php endif; ?>
            </button>
        </div>
        <div class="filter-panel" id="filter-panel"<?= $count ? '' : ' hidden' ?>>
            <?php foreach ($filters as $key => $options):
                if (!$options) continue;
                $label = $key === 'tag' ? 'Topic' : 'Location'; ?>
                <nav aria-label="Filter by <?= strtolower($label) ?>">
                    <span class="filter-label"><?= $label ?></span>
                    <span class="filter-options">
                        <?php foreach (array_merge([null], array_values($options)) as $value):
                            $query = http_build_query([$key => $value] + $active);
                            $text = $key === 'city' && $value === 'Utrecht' ? 'Utrecht or unspecified' : $value; ?>
                            <a href="./<?= $query ? '?' . e($query) : '' ?>"<?= $active[$key] === $value ? ' aria-current="page"' : '' ?>><?= e($text ?? 'All') ?></a>
                        <?php endforeach; ?>
                    </span>
                </nav>
            <?php endforeach; ?>
            <?php if ($count): ?><a class="clear" href="./">Clear filters</a><?php endif; ?>
        </div>
        <noscript><style>.filter-panel[hidden] { display: block !important; } .filter-toggle { display: none; }</style></noscript>
    </header>
    <?php
}
