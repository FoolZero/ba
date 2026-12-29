<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');

global $mybb;

echo "MyBB authenticatie test\n";
echo "=======================\n\n";

echo "UID: " . (int)($mybb->user['uid'] ?? 0) . "\n";
echo "Gebruikersnaam: " .
    ($mybb->user['username'] ?? 'Onbekend') . "\n";

echo "Gebruikersgroep: " .
    ($mybb->user['usergroup'] ?? 'Onbekend') . "\n";

echo "Cookiepad: " .
    ($mybb->settings['cookiepath'] ?? 'Onbekend') . "\n";

echo "Cookiedomein: " .
    ($mybb->settings['cookiedomain'] ?? 'Onbekend') . "\n";

echo "MyBB root: " .
    dirname(__DIR__) . '/forum' . "\n";