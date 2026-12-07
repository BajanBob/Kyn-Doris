KYN HEALTH PASSPORT with Nurse Doris  -  Pre-release 1.1.0-pre2 (6 Dec 2026)
App ID: bb.kyn.passport     Android and iPhone/iPad (one shared app)

THIS IS THE CLIENT BUILD
- Starts empty: no test member, no sample readings, real dates.
- Members enter the passport code from their welcome message (made in the KYN Passport Registry).
- Enrolment by National Registration Number switches on automatically once the registry
  server is live: set KYN_API in www/index.html, run npx cap sync, rebuild.
- Prices are hidden for TriSecure members. Renewals and tier changes are handled by the plan.
- Colours change on the 1st of each month: Sunrise Orange (Jan, Mar, May...) and Gold Standard.
- Required tick for the important health information before a passport is created.

ANDROID (phones and tablets)
 Ready-built: KYN-Health-Passport-1.1.0-pre2.apk. Open it on the phone; allow
 "Install unknown apps" once. To rebuild: install Node.js 20+ and Android Studio,
 run  npm install  then  cd android && ./gradlew assembleDebug
 For Google Play: Build > Generate Signed App Bundle (.aab) with your own upload key.

iPHONE and iPAD (one app supports both)
 Apple only installs signed apps. With a Mac, Xcode 16+ and an Apple Developer account (US$99/yr):
 npm install, open ios/App/App.xcodeproj, set your Team under Signing & Capabilities,
 then Product > Archive > Distribute App > TestFlight and invite clients by email.
 The .ipa in the release is unsigned and is for re-signing only.

Nurse Doris is not a doctor and does not diagnose. In an emergency, call 511.
Help: Client Representative · 235-8080 · passports@kynpharmacy.com
