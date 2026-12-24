<?php
// FS Holding website: form mailer. Sends contact and newsletter forms to the right company inbox.
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
function out($ok, $code = 200) { http_response_code($code); echo json_encode(['ok' => $ok]); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(false, 405);

$SITES = [
  'group'        => ['FS Holding',           'info@fsholding.com.ng'],
  'real-estate'  => ['FS Real Estate',       'info@fsrealestate.com.ng'],
  'distribution' => ['FS Distribution',      'info@fsdistribution.com.ng'],
  'energy'       => ['FS Integrated Energy', 'info@fsintegratedenergy.com.ng'],
];
$FROM = 'info@fsholding.com.ng'; // real mailbox, so bounces are not lost

// Spam trap: real visitors never fill this hidden field.
if (!empty($_POST['website'])) out(true);

// Same-site check.
$ref = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
if ($ref !== '' && !preg_match('#^https?://(www\.)?fsholding\.com\.ng(/|$)#i', $ref)) out(false, 403);

// Simple rate limit: 6 messages per 10 minutes per visitor.
$ip = $_SERVER['REMOTE_ADDR'] ?? 'x';
$rl = sys_get_temp_dir() . '/fsform_' . md5($ip);
$now = time(); $hits = [];
if (is_file($rl)) { $hits = array_filter(array_map('intval', explode(',', (string)@file_get_contents($rl))), function ($t) use ($now) { return $t > $now - 600; }); }
if (count($hits) >= 6) out(false, 429);
$hits[] = $now; @file_put_contents($rl, implode(',', $hits));

function field($k, $max) {
  $v = trim((string)($_POST[$k] ?? ''));
  $v = str_replace("\0", '', $v);
  return function_exists('mb_substr') ? mb_substr($v, 0, $max) : substr($v, 0, $max);
}
function oneline($v) { return trim(preg_replace('/[\r\n\t]+/', ' ', $v)); }

$site  = field('site', 20);  if (!isset($SITES[$site])) $site = 'group';
[$company, $to] = $SITES[$site];
$type  = field('type', 20) === 'newsletter' ? 'newsletter' : 'contact';
$email = filter_var(oneline(field('email', 200)), FILTER_VALIDATE_EMAIL);
if (!$email) out(false, 400);
$name  = oneline(field('name', 120));
$phone = oneline(field('phone', 40));
$topic = oneline(field('topic', 120));
$msg   = field('message', 6000);
$page  = oneline(field('page', 200));

if ($type === 'contact' && ($name === '' || trim($msg) === '')) out(false, 400);

if ($type === 'newsletter') {
  $subject = "[$company website] Newsletter sign-up: $email";
  $body = "New newsletter sign-up on the $company website.\n\nEmail: $email\nPage: $page\nTime: " . date('j M Y, H:i') . " (server time)\n";
} else {
  $subject = "[$company website] " . ($topic !== '' ? $topic : 'New enquiry') . " from $name";
  $body = "New enquiry from the $company website.\n\n"
        . "Name: $name\nEmail: $email\nPhone: " . ($phone !== '' ? $phone : '-') . "\nTopic: " . ($topic !== '' ? $topic : '-') . "\n"
        . "Page: $page\nTime: " . date('j M Y, H:i') . " (server time)\n\nMessage:\n$msg\n\n"
        . "Reply to this email to answer $name directly.\n";
}
$enc = function ($s) { return '=?UTF-8?B?' . base64_encode($s) . '?='; };
$headers = [
  'From: ' . $enc("$company Website") . " <$FROM>",
  'Reply-To: ' . ($name !== '' ? $enc($name) . ' ' : '') . "<$email>",
  'MIME-Version: 1.0',
  'Content-Type: text/plain; charset=UTF-8',
  'Content-Transfer-Encoding: 8bit',
  'X-Mailer: FS-Website',
];
$ok = @mail($to, $enc($subject), $body, implode("\r\n", $headers), '-f' . $FROM);
out((bool)$ok, $ok ? 200 : 500);
