<?php
/* =====================================================================
   QUEEN Fashion Group — server settings for website requests.
   Fill in the values between the quotes and save as api/config.php on the hosting.
   This file cannot be opened from a browser and is never stored in git.
   Step by step: TELEGRAM_SETUP.md
   ===================================================================== */
return [
  /* ---------- Requests → Telegram ---------- */
  // Bot token from @BotFather, e.g. '1234567890:AAH...'
  'telegram_bot_token' => '',
  // Where requests go: a group id (starts with -100...) or a personal chat id (a positive number).
  // Several at once, separated by commas: '-1001234567890, 987654321'
  'telegram_chat_id'   => '',

  /* ---------- Copy of each request by e-mail (optional) ---------- */
  'lead_email' => 'managerqueen1@gmail.com',   // where e-mail copies go

  // Option A: a mailbox on the site's domain created in the hosting panel, e.g. 'site@queen-dress.com'.
  // Leave empty to send requests to Telegram only.
  'mail_from' => '',

  // Option B (instead of A): Resend (resend.com) API key 're_...' and the sender on a domain verified there
  'resend_api_key' => '',
  'resend_from'    => 'QUEEN Fashion Group <noreply@queen-dress.com>',
];
