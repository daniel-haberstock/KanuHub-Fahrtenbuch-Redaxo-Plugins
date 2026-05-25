<?php
$page = rex_be_controller::getCurrentPagePart(2);

switch ($page) {
    case 'edit':
        require __DIR__ . '/edit.php';
        break;
    case 'settings':
        require __DIR__ . '/settings.php';
        break;
    case 'docs':
        require __DIR__ . '/docs.php';
        break;
    case 'list':
    default:
        require __DIR__ . '/list.php';
        break;
}
