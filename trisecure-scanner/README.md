# TriSecure QR Code Scanner (Android)

A small scanner for TriSecure members. It shows what a QR code does before anything opens, and opens the member's own KYN Health Passport with their PIN.

- The scanner page is `app/src/main/assets/index.html`. Official websites are the `OFFICIAL` list near the top of its script.
- The app has no internet permission. Links open in the phone's browser.
- It does not confirm cover or approve claims.
- GitHub Actions (`trisecure-scanner.yml`) builds it, tries it on an emulator and publishes the `trisecure-scanner-latest` pre-release.
- Test builds are signed with a throwaway key, so a new one only installs after removing the old one. Before wide release, sign with one permanent key kept in GitHub secrets, never in this public repository.
