<?php
/* ============================================================================
   QUEEN Fashion Group — wholesale request from the website → Telegram (+ e-mail copy)
   PHP hosting (ukraine.com.ua). The contact form posts JSON to /api/lead (see .htaccess).

   - The visitor sees "Thank you" only if the request reached at least one channel.
     Otherwise the form offers e-mail and WhatsApp with the request already filled in.
   - Keys live in api/config.php on the server (never in git: the repository is public).
   - Spam protection: hidden honeypot field + at most 5 requests per 10 minutes per IP.
   - Check the setup: open /api/lead?selftest=1 (shows what is configured, never the keys).
   Setup guide: TELEGRAM_SETUP.md
   ============================================================================ */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$cfg = is_file(__DIR__ . '/config.php') ? (require __DIR__ . '/config.php') : [];
$cfg = array_merge([
  'telegram_bot_token' => '', 'telegram_chat_id' => '',
  'lead_email' => 'managerqueen1@gmail.com', 'mail_from' => '',
  'resend_api_key' => '', 'resend_from' => 'QUEEN Fashion Group <onboarding@resend.dev>',
  // for local tests only
  'telegram_api_base' => 'https://api.telegram.org', 'resend_api_base' => 'https://api.resend.com',
], is_array($cfg) ? $cfg : []);

function reply($code, $data) { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function clean($v, $max = 200) { return mb_substr(trim(str_replace("\0", '', is_scalar($v) ? (string)$v : '')), 0, $max, 'UTF-8'); }
function one_line($v, $max) { return preg_replace('/[\r\n]+/', ' ', clean($v, $max)); }

// One chat or several, separated by commas (e.g. a managers' group, or each manager personally)
$chats = array_values(array_filter(array_map('trim', explode(',', (string)$cfg['telegram_chat_id']))));
$tgReady = $cfg['telegram_bot_token'] !== '' && count($chats) > 0;
$mailReady = $cfg['resend_api_key'] !== '' || $cfg['mail_from'] !== '';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') {
  if (($_GET['selftest'] ?? '') === '1') {
    reply(200, ['telegram_configured' => $tgReady, 'telegram_chats' => count($chats), 'email_configured' => $mailReady,
      'email_via' => $cfg['resend_api_key'] !== '' ? 'resend' : ($cfg['mail_from'] !== '' ? 'hosting_mail' : 'none'),
      'email_to' => $mailReady ? $cfg['lead_email'] : null, 'php' => PHP_VERSION, 'curl' => function_exists('curl_init')]);
  }
  reply(405, ['ok' => false, 'error' => 'method_not_allowed']);
}
if ($method !== 'POST') reply(405, ['ok' => false, 'error' => 'method_not_allowed']);

/* ---------- Rate limit: 5 requests per 10 minutes per IP ---------- */
$ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$rlFile = sys_get_temp_dir() . '/queen-leads-' . md5($ip . __DIR__);
$now = time();
$hits = array_values(array_filter(is_file($rlFile) ? (json_decode((string)@file_get_contents($rlFile), true) ?: []) : [], fn($t) => $now - $t < 600));
if (count($hits) >= 5) reply(429, ['ok' => false, 'error' => 'too_many_requests']);
$hits[] = $now; @file_put_contents($rlFile, json_encode($hits), LOCK_EX);

/* ---------- Form data ---------- */
$body = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($body)) $body = $_POST;
if (clean($body['website'] ?? '') !== '') reply(200, ['ok' => true]);   // a bot filled the hidden field: pretend all is well

$lead = [
  'name' => one_line($body['name'] ?? '', 120),
  'company' => one_line($body['company'] ?? '', 160),
  'email' => one_line($body['email'] ?? '', 160),
  'phone' => one_line($body['phone'] ?? '', 60),
  'country' => one_line($body['country'] ?? '', 80),
  'brands' => one_line($body['brands'] ?? '', 300),
  'message' => clean($body['message'] ?? '', 3000),
  'lang' => one_line($body['lang'] ?? '', 5),
  'page' => one_line($body['page'] ?? '', 400),
];
$missing = [];
foreach (['name', 'company', 'country'] as $k) if ($lead[$k] === '') $missing[] = $k;
if (!filter_var($lead['email'], FILTER_VALIDATE_EMAIL)) $missing[] = 'email';
if (empty($body['consent'])) $missing[] = 'consent';
if ($missing) reply(400, ['ok' => false, 'error' => 'missing_fields', 'missing' => $missing]);

$langs = ['en' => 'English', 'pl' => 'Polski', 'de' => 'Deutsch', 'ru' => 'Русский', 'it' => 'Italiano', 'el' => 'Ελληνικά'];
$langName = $langs[$lead['lang']] ?? ($lead['lang'] ?: '—');
$when = (new DateTime('now', new DateTimeZone('Europe/Warsaw')))->format('d.m.Y H:i');
$digits = preg_replace('/\D/', '', preg_replace('/^\s*00/', '', $lead['phone']));
$whatsapp = strlen($digits) >= 7 ? 'https://wa.me/' . $digits : '';
$subject = 'Wholesale request — ' . mb_substr($lead['company'], 0, 80) . ($lead['country'] ? ', ' . mb_substr($lead['country'], 0, 40) : '');
// Telegram buttons accept only http(s) links, so "reply by e-mail" opens Gmail with the answer started
$gmail = 'https://mail.google.com/mail/?view=cm&fs=1&to=' . rawurlencode($lead['email']) . '&su=' . rawurlencode('Re: ' . $subject);

function post_json($url, $data, $headers = []) {
  $payload = json_encode($data, JSON_UNESCAPED_UNICODE);
  $headers = array_merge(['Content-Type: application/json'], $headers);
  if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_HTTPHEADER => $headers,
      CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6]);
    $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  } else {
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $payload, 'timeout' => 12, 'ignore_errors' => true]]);
    $res = @file_get_contents($url, false, $ctx); $code = 0;
    if (isset($http_response_header[0]) && preg_match('~\s(\d{3})\s~', $http_response_header[0], $mm)) $code = (int)$mm[1];
  }
  return [$code, $res === false ? null : json_decode((string)$res, true)];
}

function lead_rows($lead, $langName, $when) {
  return [['Name', $lead['name']], ['Salon / company', $lead['company']], ['Country', $lead['country']], ['E-mail', $lead['email']],
    ['Phone', $lead['phone'] ?: '—'], ['Brands', $lead['brands'] ?: '—'], ['Message', $lead['message'] ?: '—'],
    ['Site language', $langName], ['Sent', $when . ' (Kraków time)'], ['Page', $lead['page'] ?: '—']];
}

/* ---------- Telegram ---------- */
function send_telegram($cfg, $chats, $lead, $langName, $when, $whatsapp, $gmail) {
  $lines = ['💍 <b>New wholesale request — QUEEN</b>', '',
    '<b>Name:</b> ' . h($lead['name']),
    '<b>Salon / company:</b> ' . h($lead['company']),
    '<b>Country:</b> ' . h($lead['country']),
    '<b>E-mail:</b> ' . h($lead['email']),
    '<b>Phone:</b> ' . ($lead['phone'] !== '' ? '<code>' . h($lead['phone']) . '</code>' : '—'),
    '<b>Brands:</b> ' . h($lead['brands'] ?: '—')];
  if ($lead['message'] !== '') $lines[] = "\n<b>Message:</b>\n" . h($lead['message']);
  array_push($lines, '', '<i>Site language:</i> ' . h($langName), '<i>Sent:</i> ' . h($when) . ' (Kraków time)');
  if ($lead['page'] !== '') $lines[] = '<i>Page:</i> ' . h($lead['page']);
  $buttons = [['text' => '✉️ Reply by e-mail', 'url' => $gmail]];
  if ($whatsapp) $buttons[] = ['text' => '💬 WhatsApp', 'url' => $whatsapp];
  $url = $cfg['telegram_api_base'] . '/bot' . $cfg['telegram_bot_token'] . '/sendMessage';
  $sent = 0;
  foreach ($chats as $chat) {
    $msg = ['chat_id' => $chat, 'text' => implode("\n", $lines), 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
    [, $r] = post_json($url, $msg + ['reply_markup' => ['inline_keyboard' => [$buttons]]]);
    if (empty($r['ok']) && preg_match('/button|url/i', $r['description'] ?? '')) [, $r] = post_json($url, $msg);   // the request matters more than the buttons
    if (!empty($r['ok'])) $sent++;
    else error_log('QUEEN lead: Telegram refused (chat ' . $chat . '): ' . ($r['description'] ?? 'no response'));
  }
  return $sent > 0;
}

/* ---------- E-mail copy (optional) ---------- */
function send_email($cfg, $lead, $langName, $when, $whatsapp, $subject) {
  $rows = lead_rows($lead, $langName, $when);
  $tr = '';
  foreach ($rows as [$l, $v]) $tr .= '<tr><td style="padding:9px 14px 9px 0;border-bottom:1px solid #ece6df;color:#77706a;white-space:nowrap;vertical-align:top">' . $l . '</td><td style="padding:9px 0;border-bottom:1px solid #ece6df;white-space:pre-wrap">' . h($v) . '</td></tr>';
  $links = '<a href="mailto:' . h($lead['email']) . '" style="color:#856d65">Reply by e-mail</a>' . ($whatsapp ? ' &nbsp;·&nbsp; <a href="' . h($whatsapp) . '" style="color:#856d65">WhatsApp</a>' : '');
  $html = '<!doctype html><html><body style="margin:0;padding:24px;background:#f6f4f0;font-family:Arial,Helvetica,sans-serif;color:#1a1816">'
    . '<table role="presentation" width="100%" style="max-width:600px;margin:0 auto;background:#fffefc;border-top:3px solid #1a1816">'
    . '<tr><td style="padding:24px 28px 8px"><p style="margin:0;font-size:11px;letter-spacing:.16em;text-transform:uppercase;color:#77706a">QUEEN Fashion Group · website request</p>'
    . '<h1 style="margin:8px 0 0;font-family:Georgia,serif;font-size:24px;font-weight:400">' . h($lead['company']) . '</h1></td></tr>'
    . '<tr><td style="padding:12px 28px 24px"><table role="presentation" width="100%" style="border-collapse:collapse;font-size:15px;line-height:1.5">' . $tr . '</table>'
    . '<p style="margin:18px 0 0;font-size:15px">' . $links . '</p></td></tr></table>'
    . '<p style="max-width:600px;margin:12px auto 0;font-size:12px;color:#77706a">Sent automatically from the contact form at queen-dress.com.</p></body></html>';
  $text = implode("\n", array_map(fn($r) => $r[0] . ': ' . $r[1], $rows));

  if ($cfg['resend_api_key'] !== '') {   // option 1: Resend
    $send = fn($from) => post_json($cfg['resend_api_base'] . '/emails',
      ['from' => $from, 'to' => [$cfg['lead_email']], 'subject' => $subject, 'html' => $html, 'text' => $text, 'reply_to' => $lead['email']],
      ['Authorization: Bearer ' . $cfg['resend_api_key']]);
    [$code, $r] = $send($cfg['resend_from']);
    $fallback = 'QUEEN Fashion Group <onboarding@resend.dev>';   // until the domain is verified in Resend
    if (($code === 403 || $code === 422) && $cfg['resend_from'] !== $fallback && preg_match('/domain|verif|from/i', (string)($r['message'] ?? ''))) [$code, $r] = $send($fallback);
    if ($code < 200 || $code >= 300) error_log('QUEEN lead: Resend refused: ' . $code . ' ' . ($r['message'] ?? ''));
    return $code >= 200 && $code < 300;
  }
  // option 2: the hosting's own mail (mail_from = a mailbox on the site's domain)
  $from = $cfg['mail_from'];
  $boundary = 'q' . bin2hex(random_bytes(8));
  $headers = ['MIME-Version: 1.0', 'From: =?UTF-8?B?' . base64_encode('QUEEN website') . "?= <$from>", 'Reply-To: ' . $lead['email'],
    'Content-Type: multipart/alternative; boundary="' . $boundary . '"'];
  $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
    . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$boundary--";
  $ok = @mail($cfg['lead_email'], '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", $headers), '-f' . $from);
  if (!$ok) error_log('QUEEN lead: mail() did not accept the message');
  return $ok;
}

if (!$tgReady && !$mailReady) { error_log('QUEEN lead: neither Telegram nor e-mail is set up — fill in api/config.php'); reply(500, ['ok' => false, 'error' => 'not_configured']); }
$tgOk = $tgReady ? send_telegram($cfg, $chats, $lead, $langName, $when, $whatsapp, $gmail) : false;
$mailOk = $mailReady ? send_email($cfg, $lead, $langName, $when, $whatsapp, $subject) : false;
$delivered = array_keys(array_filter(['telegram' => $tgOk, 'email' => $mailOk]));
if (!$delivered) reply(502, ['ok' => false, 'error' => 'delivery_failed']);
reply(200, ['ok' => true, 'delivered' => $delivered]);
