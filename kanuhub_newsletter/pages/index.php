<?php

echo rex_view::title('Newsletter');

$subpage = rex_be_controller::getCurrentPagePart(2);

switch ($subpage) {
    case 'queue':
        include __DIR__ . '/queue.php';
        break;
    case 'stats':
        include __DIR__ . '/stats.php';
        break;
    case 'settings':
        include __DIR__ . '/settings.php';
        break;
    default:
        include __DIR__ . '/newsletters.php';
        break;
}
