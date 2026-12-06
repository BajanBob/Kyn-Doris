KYN HEALTH PASSPORT with Nurse Assistant  -  Test build 1.0.7 (26 Nov 2026)
App ID: bb.kyn.passport          Test member: Jane Doe (fictitious)   Test PIN: 246810   Test code: KYN-JD7F-3K92-QXMY

WHAT'S NEW IN THIS BUILD
- Nurse Assistant (Nurse Doris) built in: RED / ORANGE / BLUE guidance
- Up to two Health Trustees by WhatsApp number; holder ticks what each receives
  (RED alerts, ORANGE alerts, latest readings, Nurse Assistant results,
  name/DOB/age, long-term conditions) and can revoke either at any time
- AES-256-GCM encryption, key locked by 6-digit PIN (PBKDF2-SHA256, 310,000 rounds)
- Works offline; nothing leaves the phone unless the holder shares it
- NEW 1.0.4: activation codes carry a check character (matches the KYN Registry),
  so a mistyped code is caught at once, even offline
- NEW 1.0.6: enrol with your 10-digit National Registration Number; the KYN registry
  checks it is not already enrolled and gives you a code (test mode: test NRN 800314-0123)
- NEW 1.0.6: Family pack: add spouse, children and dependants; each gets their own code.
  Under-18s get their own encrypted passport on the parent's phone (choose on lock screen)
- NEW 1.0.6: prices hidden for TriSecure members; activation notice sent to the registry
- NEW 1.0.5: a recovery code is shown once at activation; "Forgot your PIN?" on the
  lock screen uses it to set a new PIN. Passport > Security > New recovery code replaces it
- NEW 1.0.4: Move to a new phone. Passport > Security > Move to a new phone gives an
  encrypted backup; on the new phone tap "Moving from another phone?", paste, enter PIN

QUICKEST WAY TO TEST (no install, iPhone and Android)
Open the KYN Health Passport link on the phone, then:
  iPhone: Safari > Share > Add to Home Screen
  Android: Chrome > menu > Add to Home screen

ANDROID  (produces the .apk)
 1. Install Node.js 20+ and Android Studio (includes the Android SDK and JDK 21).
 2. Unzip, open a terminal in this folder and run:   npm install
 3. Either open the "android" folder in Android Studio and choose
    Build > Build App Bundle(s) / APK(s) > Build APK(s),
    or run:   cd android  then  ./gradlew assembleDebug      (Windows: gradlew.bat assembleDebug)
 4. The APK is at android/app/build/outputs/apk/debug/app-debug.apk
 5. Send it to testers' phones; they allow "Install unknown apps" once and tap the file.
 For Google Play internal testing: Build > Generate Signed App Bundle (.aab), upload to
 Play Console > Testing > Internal testing (Google Play developer account, US$25 one time).

iOS  (iPhone)
 Apple does not allow installing an app from a zip. Testers get it through TestFlight.
 1. A Mac with Xcode 16 or later, and an Apple Developer account (US$99 a year).
 2. Unzip, run:   npm install
 3. Open ios/App/App.xcodeproj in Xcode (Swift packages download automatically).
 4. Select the "App" target > Signing & Capabilities > choose your Team.
 5. Plug in an iPhone and press Run to test directly, or
    Product > Archive > Distribute App > TestFlight, then invite testers by email.

CHANGING THE APP
 Edit www/index.html, then run:   npx cap sync
 The web page and the apps share the same code.

TEST NOTES
- Bluetooth sharing is shown as a simulation in this build.
- WhatsApp buttons open WhatsApp with the message ready; the holder presses Send.
- Revoking a trustee stops future messages; messages already sent stay on their phone.
- The Nurse Assistant is not a doctor and does not diagnose. Emergency: call 511.
