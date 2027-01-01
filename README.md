# Gift Net

![A caribou in a snowy pine forest with icicles](./public/winter.svg)

Gift Net is a shared, account-free holiday gift exchange app. Create a group by drawing names, send each person their own private link, and save the separate organizer link to run future draws and review past pairings.

## Run locally

Requires PHP 8.2 or later. No dependencies or database setup are needed.

```powershell
php -S 127.0.0.1:8080 -t public
```

Open <http://127.0.0.1:8080>. This address works only on your machine; deploy the app at a shared HTTPS URL before sending links to other people.

## Draws and history

- Enter 2–60 distinct names, one per line. Use the same name across draws so history follows that person; letter case does not matter.
- Every person gives to and receives from exactly one other person. The draw minimizes the number of repeated giver-to-recipient pairings, favoring less frequent pairings when repeats are unavoidable. Equal-cost draws can vary; they are not sampled uniformly.
- Each group holds up to 100 rounds. To preserve its history, open the organizer link instead of starting from the homepage. Participants can still open links from earlier rounds.
- Anyone with the organizer link can view all matches and run future draws. Each participant link grants access to one assignment; anyone it's forwarded to can read it. There is no account recovery or email delivery. Keep the organizer link in a private place and send only the individual links to participants.

## Deploy

**Preferred:** Point your site's document root at `public` on a PHP-capable HTTPS host. Shared links require the PHP API; a static-only host cannot run the app. PHP must receive the `Authorization` header (configure it explicitly if your FastCGI setup omits it). Keep `display_errors` off and avoid logging authorization headers. Link credentials are in URL fragments and are sent to PHP in the authorization header, not in the request URL.

**Apache shared hosting with a fixed document root:** Upload the root `.htaccess`, `public`, and `src` to the site directory (for example, `public_html` or `public_html/giftnet`). Do not upload `.git`, tests, or any existing `data` directory. Open the site or subdirectory URL, without `/public`; the rewrite keeps asset and API URLs at that address, and unlisted paths are forbidden.

1. Create a writable directory **outside** the Apache document root, for example `/home/YOUR_ACCOUNT/gift-net-data`. Set `GIFT_NET_DATA_DIR` to its absolute path in the hosting control panel or uncomment and edit the `SetEnv` line in `.htaccess`. Move any existing exchange JSON files there before switching deployments.
2. Use Apache 2.4.13 or later with `mod_rewrite`, a permitted `FollowSymLinks` or `SymLinksIfOwnerMatch` setting, and overrides for `FileInfo`, `Options` (`Indexes`, `MultiViews`), and `AuthConfig` (`CGIPassAuth`). The `SetEnv` option also needs `mod_env`. Ask your host if overrides are unavailable or Apache returns HTTP 500 immediately. If the folder already contains a `.htaccess`, merge the rules rather than overwriting it, and keep unrelated sites out of the Gift Net directory.
3. Before entering real names, load the app, draw with test names, and open a participant link. Confirm direct URLs such as `src/exchanges.php`, `data/`, `public/index.html`, and `README.md` return 403 or 404. If the rewrites are ignored or PHP cannot receive the bearer token, ask your host to enable the required configuration before using the app.

With the preferred document root, PHP defaults to a private `data` directory alongside `public`; if PHP cannot write there, configure `GIFT_NET_DATA_DIR` as above. The API refuses to use a data directory inside the document root, even if `.htaccess` blocks direct access. Use a local filesystem with working `flock` and atomic rename. Back up the data directory; names and pairings are stored in JSON, not encrypted at rest. There is no automatic expiry or user-facing deletion. To retire a group, the operator can remove its JSON and lock files while the app is stopped. For a public deployment, configure host-level rate limits and a storage quota for unauthenticated group creation.

The footer links to the [Terms](./public/terms.html) and [Privacy Policy](./public/privacy.html). Before publishing, review them for your deployment, including your contact details and your host's logging, backup, and retention practices.

## Homepage preview

![Gift Net homepage at 1024 × 768, showing the winter illustration and the exchange setup and quick guide sections](./homepage.png)

## Test

```powershell
php tests\exchanges.php
node --check public\app.js
```

The PHP tests use a temporary directory and do not touch live exchanges.
