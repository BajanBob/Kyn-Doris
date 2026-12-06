# KYN Health Passport with Nurse Doris

The KYN Health Passport app with Nurse Doris, the built-in Nurse Assistant, for Android and iPhone (Capacitor 8).

**Pre-release 1.1.0-pre2.** The phone apps run in client mode (empty, real dates); the web link stays in test mode. Fictitious test member: Jane Doe. Activation code: `KYN-JD7F-3K92-QXMY`. PIN: `246810`.

## Get the test apps

Every push to `main` builds the apps on GitHub. The newest ones are on the **Releases** page, under **test-latest**:

- **Android:** download `KYN-Health-Passport-test.apk` on the phone and open it. Allow "Install unknown apps" once when Android asks.
- **iPhone:** `KYN-Health-Passport-unsigned.ipa` is not signed. Apple only allows signed apps on an iPhone, so it must be signed with an Apple Developer account before it will install. The usual route for testers is TestFlight: open `ios/App/App.xcodeproj` in Xcode, set your Team, then Product > Archive > Distribute > TestFlight.

## What's in this build

- AES-256-GCM encryption on the phone. The key is locked by a 6-digit PIN (PBKDF2-SHA256, 310,000 rounds).
- Nurse Doris (Nurse Assistant): gives RED, ORANGE or BLUE guidance.
- Up to two Health Trustees, added by WhatsApp number. The holder chooses what each one receives and can revoke either at any time.
- Activation codes carry a check character that matches the KYN Registry.
- A recovery code is given at activation and resets a forgotten PIN.
- Move to a new phone: an encrypted backup the holder restores on the new phone with their PIN.
- Enrolment by National Registration Number, with a duplicate check against the KYN registry.
- Family pack: each person on the policy gets their own code; under-18s get their own encrypted passport on the parent's phone.
- Codes sent by Names Miner: each code only activates with the holder's own National Registration Number (see `server/README.md`, Sending codes with Names Miner).
- Registry server for Wix: see `server/README.md`.

## Changing the app

Edit `www/index.html`, then run `npm install` and `npx cap sync`. To build on your own machine, see `README_TESTING.txt`.

Nurse Doris is not a doctor and does not diagnose. In an emergency, call 511.
