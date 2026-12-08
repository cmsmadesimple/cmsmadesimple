<?php
if (!isset($gCms)) {
    exit;
}

$action = isset($params['action']) ? trim((string) $params['action']) : 'challenge';
if ($action === 'setup') {
    include __DIR__ . '/action.setup.php';
    return;
}
include __DIR__ . '/action.challenge.php';
