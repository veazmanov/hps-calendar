<?php
declare(strict_types=1);

date_default_timezone_set('Europe/Amsterdam');

// Used when the request has no Host header
const SITE_HOST = 'hps-calendar.vjbe.net';

require_once __DIR__ . '/lib/events.php';
require_once __DIR__ . '/lib/format.php';
require_once __DIR__ . '/lib/render.php';
require_once __DIR__ . '/lib/layout.php';
