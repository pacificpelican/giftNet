# Gift Net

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

Serve **only `public`** from a PHP-capable HTTPS host. The static frontend is separate from the draw and storage code, but shared links require the PHP API; a static-only host cannot run the app. PHP must receive the `Authorization` header (configure it explicitly if your FastCGI setup omits it). Keep `display_errors` off and avoid logging authorization headers. Link credentials are in URL fragments and are sent to PHP in the authorization header, not in the request URL.

By default, PHP creates a private `data` directory alongside `public`. If PHP cannot write there, set `GIFT_NET_DATA_DIR` to an existing, writable directory **outside the web root**. Use a local filesystem with working `flock` and atomic rename. Back up the data directory; names and pairings are stored in JSON, not encrypted at rest. There is no automatic expiry or user-facing deletion. To retire a group, the operator can remove its JSON and lock files while the app is stopped. For a public deployment, configure host-level rate limits and a storage quota for unauthenticated group creation.

## Test

```powershell
php tests\exchanges.php
node --check public\app.js
```

The PHP tests use a temporary directory and do not touch live exchanges.
