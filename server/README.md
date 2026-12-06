# KYN Passport Registry server (Wix Velo)

The live registry the app talks to: it checks NRNs, hands out codes and records activations.

1. In Wix: Dev Mode on. Create the collections `KynCodes`, `KynEligible` and `KynRate` (fields listed at the top of `backend/http-functions.js`), all with **Admin-only** permissions.
2. Secrets Manager: add `KYN_NRN_KEY` (a random string of 32 or more characters) and `KYN_ADMIN_KEY`.
3. Copy `backend/http-functions.js` into the site's backend and publish the site.
4. Load codes: export a CSV from the KYN Passport Registry, then import its `code` column into `KynCodes` with status `available`.
5. Load eligibility: the insurer runs `tools/hash-eligibility.js` with the same `KYN_NRN_KEY` and imports the result into `KynEligible`. No NRN leaves their computer.
6. In the app (`www/index.html`) set `KYN_API` to `https://<your-site>/_functions`, then run `npx cap sync` and rebuild.

## Sending codes with Names Miner (invitations)

Use this to send each TriSecure member their own passport code by SMS, WhatsApp or email. The code only opens with that person's National Registration Number.

1. In `KynCodes`, add the fields `policy` (text), `invitedAt` (date), `expiresAt` (date) and `tries` (number).
2. On a trusted office computer, run:
   `KYN_NRN_KEY=<same secret> node tools/make-invitations.js --applications trisecure.csv --registry registry.csv`
   It matches the TriSecure applications to the registry by NRN and writes four files to `invites/`:
   - `KynCodes-invites.csv` → import into `KynCodes` (status `invited`, NRN stored only as a keyed hash)
   - `KynEligible-invites.csv` → import into `KynEligible`
   - `NamesMiner-send.csv` → load into Names Miner (name, phone, email, code, link; **no NRNs**)
   - `problems.csv` → people not sent a code: NRN not in the registry, duplicate NRN, wrong length, or no phone or email
   Options: `--days 14` (code expiry), `--link https://www.kynpharmacy.com/join`, `--id-length 10`.
3. In Names Miner, choose **Load invitation list** and pick `NamesMiner-send.csv`. Write the message with `{name}`, `{code}` and `{link}`, then send. The good-neighbour limits apply as usual.
4. The person taps their link, enters their NRN, adds their details and a PIN. The registry (`invite/redeem`) accepts the code only with the NRN it was issued for. Five wrong NRNs lock the code (status `void`), and expired codes are refused.

Offline mode (no `KYN_API`): the link also carries a short check value (`v`), so the app still refuses a wrong NRN. A live registry is the stronger check, because only it can lock a code after wrong tries across phones. Delete `trisecure.csv`, `registry.csv` and the `invites/` folder after use.

Test with the app in test mode first (empty `KYN_API`), then against the live site with one staff member's NRN.

## The instant registry on www.kynpharmacy.com (PHP, Namecheap)

The website zip carries the registry itself in `api/`: no Wix needed. It runs on the Namecheap cPanel hosting with PHP 8.1 or newer and SQLite (both standard there).

- `api/index.php`: `check` (NRN, typed twice in the app), `enrol/claim` (the passport code is made when the person taps Save), `activated`, `invite/redeem`.
- `api/admin.php`: the office page. First visit sets the password. Shows sign-ups, loads TriSecure's eligibility list (column `nrn`, optional `tier`, `policy`; or the hashed file from `tools/hash-eligibility.js`), loads `KynCodes-invites.csv` from `tools/make-invitations.js`, downloads registrations, and voids a code so someone can sign up again.
- Data lives in `~/kyn-data/` (outside `public_html`): `registry.sqlite` and `config.php` with the NRN key. NRNs are stored only as HMAC-SHA256 with that key, plus the last 4 digits for phone support. Back up `~/kyn-data/` regularly.
- Until an eligibility list is loaded, anyone with a valid NRN can sign up. Load TriSecure's list to allow members only.
