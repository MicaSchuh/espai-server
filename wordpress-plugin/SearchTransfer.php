<?php
namespace app\espai\wordpress;

// This file has no HTTP entry point. The child does not load WordPress or a session.
if (PHP_SAPI !== 'cli' || defined('ABSPATH') || realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__
    || ($argv[1] ?? '') !== '--espai-search') {
  exit(1);
}

foreach (['curl_init', 'curl_setopt_array', 'curl_getinfo', 'curl_multi_init', 'curl_multi_add_handle',
          'curl_multi_exec', 'curl_multi_select', 'curl_multi_info_read', 'curl_multi_getcontent',
          'curl_multi_remove_handle'] as $required) {
  if (!function_exists($required)) {
    exit(1);
  }
}

// No credentials, query or result on the command line, in environment variables or on disk.
// Before "ready" the parent may safely choose the synchronous path instead.
echo "ready\n";
$input = json_decode(stream_get_contents(STDIN), true);
if (!is_array($input) || count($input) !== 4) {
  exit(1);
}
[$url, $authorization, $payload, $timeout] = $input;
if (!is_string($url) || !preg_match('~^https?://[^?#]+/webservice/season/[0-9]+/productions/search$~D', $url)
    || !is_string($authorization) || !is_string($payload) || $timeout !== 5) {
  exit(1);
}

$handle = curl_init($url);
$multi = curl_multi_init();
if (!$handle || !curl_setopt_array($handle, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $authorization,
                          'Content-Type: application/json'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_CONNECTTIMEOUT => $timeout,
    CURLOPT_TIMEOUT => $timeout,
]) || curl_multi_add_handle($multi, $handle) !== CURLM_OK) {
  exit(1);
}

// Keep servicing libcurl even when the page builder blocks for several seconds.
// The first byte acknowledges dispatch. No response bytes leave before CURLMSG_DONE.
$sent = false;
do {
  if (curl_multi_exec($multi, $running) !== CURLM_OK) {
    exit(1);
  }
  if (!$sent && curl_getinfo($handle, CURLINFO_REQUEST_SIZE) > 0) {
    echo 'S';
    $sent = true;
  }
  if ($running && curl_multi_select($multi, 0.05) === -1) {
    usleep(1000);
  }
} while ($running);

$done = curl_multi_info_read($multi);
$status = curl_getinfo($handle, CURLINFO_HTTP_CODE);
$body = curl_multi_getcontent($handle);
curl_multi_remove_handle($multi, $handle);
if (!$sent || !$done || $done['msg'] !== CURLMSG_DONE || $done['handle'] !== $handle
    || $done['result'] !== CURLE_OK || $status < 200 || $status >= 300 || !is_string($body)) {
  exit(1);
}
echo strlen($body), "\n", $body;

