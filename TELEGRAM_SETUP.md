# Website requests → Telegram

The form on the Contacts page (all 6 languages, including "Request price" from a dress page) sends each request to `/api/lead`.
The server (`api/lead.php`) posts it to Telegram. An e-mail copy to managerqueen1@gmail.com is optional.

- The visitor sees "Thank you" **only if the request actually arrived**.
- If it did not arrive, the visitor sees "Send by e-mail" and "Send via WhatsApp" buttons with the request already written. Nothing is lost.
- Keys are stored only on the hosting in `api/config.php`. They are not in the website code or in git.
- Spam protection: a hidden trap field for bots and at most 5 requests per 10 minutes from one address.
- In Telegram, each request has a "Reply by e-mail" button (opens Gmail with the reply started) and a "WhatsApp" button if a phone was given.

Setup takes about 10 minutes.

---

## 1. Create the Telegram bot

1. In Telegram, open **@BotFather** → `/newbot` → give it a name (e.g. *QUEEN requests*) and a username ending in `bot`.
2. BotFather sends a **token** like `1234567890:AAH...`. This is `telegram_bot_token`.
3. Decide where requests go:
   - **a group** (best when several managers read them): create a group, add the managers and the bot, then write any message in the group;
   - **a personal chat**: open the bot and press **Start**.
4. Open in a browser (with your token):
   `https://api.telegram.org/bot<TOKEN>/getUpdates`
   Find `"chat":{"id": ...}`. This is `telegram_chat_id`. A group id is negative (`-100...`), a personal chat id is positive.
   If you see `"result":[]`, write to the bot or in the group again and refresh the page.
5. Several chats at once (for example, each manager personally): list the ids separated by commas, `'-1001234567890, 987654321'`. Every person must press **Start** in the bot first.

## 2. Build and upload the site

1. In the project folder run `node build-hosting.mjs`.
   It creates the folder **Hosting upload** with `public_html/` (the whole site) and `queen-site.zip`.
2. ukraine.com.ua → **Hosting** → your site → **File Manager** → open the site's root folder (usually `queen-dress.com/www`).
3. Upload `queen-site.zip` and **Extract** it there. Hidden files must be included: check that `.htaccess` is in the root folder.
4. Settings in the hosting panel for the site:
   - **PHP version**: 8.1 or newer.
   - **SSL**: issue a free Let's Encrypt certificate for `queen-dress.com` and `www.queen-dress.com`, then turn on the **redirect to HTTPS**.

## 3. Add the keys

Open `api/config.php` in the File Manager (**Edit**) and fill in:

| Setting | Value |
|---|---|
| `telegram_bot_token` | the token from BotFather |
| `telegram_chat_id` | the chat id from getUpdates |
| `mail_from` | *(optional)* a mailbox on the domain created in the hosting panel → Mail, e.g. `site@queen-dress.com`. Then every request is also e-mailed to `lead_email`. |
| `lead_email` | *(optional)* where e-mail copies go. Default: managerqueen1@gmail.com |

Save. No restart is needed.

Tip: you can also fill in `api/config.php` before uploading. `node build-hosting.mjs` keeps a filled-in config in later builds, so updates never wipe the keys.

## 4. Check

1. Open `https://queen-dress.com/api/lead?selftest=1`. You should see:
   `{"telegram_configured":true,"telegram_chats":1,...}`
   (the page never shows the keys themselves).
2. Send a test request from the Contacts page. It should arrive in Telegram within a second, and the page should say "Thank you".

## If something does not work

| What you see | Cause and fix |
|---|---|
| selftest: `"telegram_configured":false` | Token or chat id is empty in `api/config.php` |
| selftest page shows 404 or downloads a file | `.htaccess` was not uploaded (hidden file), or PHP is off. Upload `.htaccess` from `public_html`; the form also tries `/api/lead.php` directly |
| On the site: "We could not send your request" | Telegram refused. Hosting panel → **Logs** → error log: look for `QUEEN lead: Telegram refused` |
| `chat not found` | Wrong chat id, the bot is not in the group, or Start was not pressed in the personal chat |
| `Unauthorized` | Wrong bot token |
| `group chat was upgraded to a supergroup` | The group changed its id. Run getUpdates again and use the new `-100...` id |
| `bot was blocked by the user` | That person blocked the bot: unblock it and press Start |
| E-mail copies do not arrive | Check Spam in Gmail; `mail_from` must be a real mailbox on queen-dress.com created in the hosting panel |

Code: form markup in `lib/render.mjs` (contactPage), browser logic in `assets/js/contact.js`, server in `hosting/api/lead.php`, Apache settings in `hosting/.htaccess`.
