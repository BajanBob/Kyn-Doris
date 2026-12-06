# KYN Passport Registry server (Wix Velo)

The live registry the app talks to: it checks NRNs, hands out codes and records activations.

1. In Wix: Dev Mode on. Create the collections `KynCodes`, `KynEligible` and `KynRate` (fields listed at the top of `backend/http-functions.js`), all with **Admin-only** permissions.
2. Secrets Manager: add `KYN_NRN_KEY` (a random string of 32 or more characters) and `KYN_ADMIN_KEY`.
3. Copy `backend/http-functions.js` into the site's backend and publish the site.
4. Load codes: export a CSV from the KYN Passport Registry, then import its `code` column into `KynCodes` with status `available`.
5. Load eligibility: the insurer runs `tools/hash-eligibility.js` with the same `KYN_NRN_KEY` and imports the result into `KynEligible`. No NRN leaves their computer.
6. In the app (`www/index.html`) set `KYN_API` to `https://<your-site>/_functions`, then run `npx cap sync` and rebuild.

Test with the app in test mode first (empty `KYN_API`), then against the live site with one staff member's NRN.
