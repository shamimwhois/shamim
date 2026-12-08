# Google Play Protect Appeal & Google Play Publishing Kit (`ShamimStack v4.4.0`)

Use this turnkey submission kit to permanently clear Google Play Protect's **"App blocked to protect your device" / "Play Protect doesn't recognize this app's developer"** warning for sideloaded installs of `com.shamimstack.devfolio`, or to publish directly via Google Play Console.

---

## Verified Technical Compliance (Already Completed in `v4.4.0`)

| Check | Status in `v4.4.0` |
| --- | --- |
| Branded App Icon Suite | Custom ShamimStack `>_` adaptive, Android 13+ monochrome, all 5 mipmap PNG densities + 512×512 Play Store icon (`mobile/android/playstore/ic_launcher_playstore_512.png`) |
| Minimal Permissions | Strictly 3 benign permissions only: `INTERNET`, `ACCESS_NETWORK_STATE`, `POST_NOTIFICATIONS` (zero SMS, Call Log, Accessibility, Camera, Location, Contacts, Boot Persistence, Foreground Service, or Wake Lock) |
| Exported Broadcast Receivers | **Zero** (`androidx.profileinstaller.ProfileInstallReceiver` stripped via `tools:node="remove"`) |
| Cryptography & Dependencies | Zero deprecated alpha/Tink/protobuf SDKs — pure native Android `KeyStore` `AES/GCM/NoPadding` |
| Bytecode Transparency | R8 dead-code/resource shrinking with `-dontobfuscate` (auditable `com.shamimstack.devfolio.*` classes) |
| Network Security | `android:usesCleartextTraffic="false"` + strict `network_security_config.xml` (HTTPS only) |
| APK Signature Scheme | Consistent v2 + v3 release signing key (`F1:13:DA:A4:...`) |
| Domain & Privacy Verification | `https://www.shamimstack.com/.well-known/assetlinks.json` + `https://www.shamimstack.com/privacy` |

---

## Option A — Free & Official Google Play Protect Appeal (1-Minute Submission)

1. Make sure `v3` is deployed on Hostinger (`www.shamimstack.com`) so both `https://www.shamimstack.com/.well-known/assetlinks.json` and `https://www.shamimstack.com/privacy` return `HTTP 200`.
2. Open Google's official Play Protect Appeals Form:
   - **URL:** https://support.google.com/googleplay/android-developer/contact/protectappeals
3. Copy-paste the exact fields below:

- **Developer / Publisher Name:** `Md. Shamim Hossain (ShamimStack)`
- **Contact Email:** `hello@shamimstack.com`
- **Package Name:** `com.shamimstack.devfolio`
- **App Name:** `ShamimStack`
- **Version:** `4.4.0` (`versionCode: 4`)
- **Direct Public APK Download URL:**
  `https://github.com/shamimwhois/shamim/releases/download/v4.4.0/shamim-mobile-v4.4.0.apk`
- **Release Signing Certificate SHA-256:**
  `F1:13:DA:A4:5A:AA:91:49:19:5F:EE:1F:A3:52:26:9E:EE:09:5A:10:1C:ED:79:BA:86:F4:4E:04:6E:E5:AB:18`
- **Official Website & Digital Asset Links:**
  `https://www.shamimstack.com` & `https://www.shamimstack.com/.well-known/assetlinks.json`
- **Privacy Policy URL:**
  `https://www.shamimstack.com/privacy`
- **English Explanation / Context (Copy-Paste):**
  > ShamimStack (`com.shamimstack.devfolio`) is the official open-source Android companion app for https://www.shamimstack.com, distributed via our official GitHub Releases (https://github.com/shamimwhois/shamim/releases) and linked from https://www.shamimstack.com/download.
  >
  > The application is a standard Jetpack Compose REST API client communicating exclusively over HTTPS with https://www.shamimstack.com/api/v1. It requests only 3 standard permissions (`INTERNET`, `ACCESS_NETWORK_STATE`, and optional `POST_NOTIFICATIONS` after sign-in), has zero exported broadcast receivers, zero third-party ad/tracking/obfuscation SDKs, uses native Android KeyStore AES-256-GCM for session tokens, and is cryptographically linked to our domain via `https://www.shamimstack.com/.well-known/assetlinks.json`.
  >
  > Please review and whitelist our signing certificate (`F1:13:DA:A4:5A:AA:91:49:19:5F:EE:1F:A3:52:26:9E:EE:09:5A:10:1C:ED:79:BA:86:F4:4E:04:6E:E5:AB:18`) and package (`com.shamimstack.devfolio`) so users installing directly from our website and GitHub Releases are not falsely blocked by Play Protect.

---

## Option B — Permanent Zero-Warning Distribution via Google Play Console (`.aab`)

`v4.4.0` also produces a signed **Android App Bundle** ready for Google Play Console:
- **Local Artifact Path:** `mobile/android/dist/shamim-mobile-v4.4.0.aab`
- **512×512 Play Store Icon:** `mobile/android/playstore/ic_launcher_playstore_512.png`
- **Privacy Policy URL:** `https://www.shamimstack.com/privacy`
- Upload to **Google Play Console** (Internal Testing, Closed Testing, or Production) to enroll under Google Play App Signing and eliminate Play Protect unknown-developer prompts permanently.
