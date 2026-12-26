<?php
// Run: php tests/test_api.php
require __DIR__ . '/../index.php';

$failures = 0;
function check(string $name, bool $ok): void {
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL') . ": $name\n";
    if (!$ok) $failures++;
}

$token = signJwt('demo@example.com');
check('JWT round-trip verifies', verifyJwt($token));
check('tampered JWT rejected', !verifyJwt(substr($token, 0, -2) . 'xx'));
check('valid task passes', validateTask(['title' => 'Learn APIs', 'priority' => 'high']) === []);
check('invalid task has 3 errors',
    count(validateTask(['title' => 'x', 'priority' => 'urgent', 'done' => 'yes'])) === 3);

exit($failures === 0 ? 0 : 1);
