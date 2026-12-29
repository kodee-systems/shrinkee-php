<?php
// A local stand-in for the API for `php -S`. State lives in files under STUB_DIR.
declare(strict_types=1);

$dir = (string) getenv('STUB_DIR');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$scenarioFile = $dir . '/scenario.json';
$logFile = $dir . '/requests.jsonl';

if ($path === '/__scenario') {
    file_put_contents($scenarioFile, file_get_contents('php://input'));
    file_put_contents($logFile, '');
    file_put_contents($dir . '/served', '0');
    http_response_code(204);
    return;
}

$scenario = is_file($scenarioFile) ? (string) file_get_contents($scenarioFile) : 'ok';
$served = (int) @file_get_contents($dir . '/served') + 1;
file_put_contents($dir . '/served', (string) $served);
$headers = [];
foreach (getallheaders() as $name => $value) {
    $headers[strtolower($name)] = $value;
}
$file = null;
foreach ($_FILES as $name => $info) {
    $file = ['field' => $name, 'filename' => $info['name'], 'bytes' => $info['size'], 'sha1' => sha1_file($info['tmp_name'])];
}
file_put_contents($logFile, json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'path' => $path,
    'headers' => $headers,
    'fields' => $_POST,
    'file' => $file,
    'at' => microtime(true),
]) . "\n", FILE_APPEND);

$image = 'RIFF....WEBPstub-image-bytes';
[$kind, $a, $b] = array_pad(explode(':', $scenario), 3, '');
$error = static function (int $status, array $extra = []) {
    http_response_code($status);
    header('Content-Type: application/json');
    header('X-Request-Id: req_err');
    foreach ($extra as $name => $value) {
        header($name . ': ' . $value);
    }
    echo json_encode(['error' => ['code' => 'E_' . $status, 'message' => 'stub E_' . $status, 'details' => ['docs_url' => 'https://shrinkee.com/docs/errors#E_' . $status]]]);
};
if ($path === '/v1/whoami') {
    if ($kind === 'error') {
        $error((int) $a);
        return;
    }
    header('Content-Type: application/json');
    echo json_encode(['userId' => 'u1', 'apiKeyId' => 'k1', 'accountId' => 'a1', 'organization' => 'o1', 'workspaceId' => 'w1', 'workspaceName' => 'Team']);
    return;
}
if ($kind === 'error') {
    $error((int) $a, $b === 'date' ? ['Retry-After' => gmdate('D, d M Y H:i:s', time() + 30) . ' GMT'] : ($b === 'retry' ? ['Retry-After' => '0'] : []));
    return;
}
if ($kind === 'errorcode') {
    http_response_code((int) $a);
    header('Content-Type: application/json');
    header('X-Request-Id: req_err');
    header('Retry-After: 40000');
    echo json_encode(['error' => ['code' => $b, 'message' => 'stub ' . $b, 'details' => new stdClass()]]);
    return;
}
if ($kind === 'flaky' && $served <= (int) $a) {
    $error((int) $b, ['Retry-After' => '0']);
    return;
}
if ($kind === 'flaky-date' && $served <= (int) $a) {
    $error((int) $b, ['Retry-After' => gmdate('D, d M Y H:i:s', time() - 5) . ' GMT']);
    return;
}
if ($kind === 'html') {
    http_response_code(502);
    header('Content-Type: text/html');
    echo '<html>Bad gateway</html>';
    return;
}
if ($kind === 'empty') {
    http_response_code(500);
    return;
}
if ($kind === 'brokenjson') {
    http_response_code(500);
    header('Content-Type: application/json');
    echo '{not json';
    return;
}
if ($kind === 'slow') {
    usleep((int) $a * 1000);
}
if ($kind === 'fatal-after' && $served > (int) $a) {
    $error(402);
    return;
}
header('X-Request-Id: req_ok');
if ($kind === 'original-kept') {
    header('Content-Type: image/png');
    header('X-Shrinkee-Result: original-kept');
    echo $file ? (string) file_get_contents($_FILES[array_key_first($_FILES)]['tmp_name']) : $image;
    return;
}
header('Content-Type: image/webp');
echo $image;
