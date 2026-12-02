Shipping a mobile app is not one step but two separate release pipelines, each with its own accounts, signing rules, listing requirements and review process. This release checklist covers the App Store and Google Play together, so nothing is discovered for the first time on launch week.

It is written for Flutter projects, but most items apply to any iOS and Android app. Work through it a few weeks before your target date, because several items depend on people outside the development team: the legal owner of the business, whoever writes the privacy policy, and whoever approves the store copy in both languages.

## Accounts and ownership

The developer accounts are the foundation of everything else, and they should belong to the client, not to the agency or a freelancer.

- **Apple Developer Program:** enrol as an organisation if the app is published under a company name. Apple typically asks organisations for a D-U-N-S number as part of verification, so start this early and check Apple's current enrolment requirements.
- **Google Play Console:** create the account under the business, complete identity verification, and fill in the developer profile that users will see.
- **Team access:** invite developers with role-based access instead of sharing the owner's login. Both consoles support this.
- **Billing and tax details:** if the app sells anything, the payments and tax forms must be completed by the account owner before paid features can go live.

<aside data-callout="warning">

**Warning:** An app published from a developer's personal account can be transferred later, but it is slow and sometimes complicated. Set up the client-owned accounts before the first upload.

</aside>

## App identity and signing

### Identifiers

Pick the iOS bundle identifier and the Android application ID once, in reverse-domain form (for example `com.clientname.app`), and treat them as permanent. Changing either after release effectively creates a new app.

### Android keys

Google Play requires App Signing by Google Play for new apps: Google holds the app signing key, and you sign uploads with an **upload key**. Generate the upload keystore as described in the [Flutter Android deployment guide](https://docs.flutter.dev/deployment/android):

```bash
keytool -genkey -v -keystore ~/upload-keystore.jks -keyalg RSA \
  -keysize 2048 -validity 10000 -alias upload
```

Store the keystore file and its passwords in the client's password manager, with a second backup. If the upload key is lost, it can be reset through Play Console support, but that takes time you may not have during an urgent fix. Never commit the keystore or `key.properties` to the repository.

### iOS certificates

Let Xcode manage signing where possible, with certificates and provisioning profiles created under the client's team. Document which Apple ID owns them.

## Store listing in Arabic and English

Each store lets you add localised listings. For a bilingual product, treat the Arabic listing as a first-class deliverable, not a translation done the night before.

| Item | What to prepare |
| --- | --- |
| App name and subtitle | Short, clear, checked for length limits in each store |
| Description | Written for each language, not machine-translated |
| Keywords (App Store) | Researched separately for Arabic and English search terms |
| Screenshots | Captured per locale, with the Arabic UI in RTL |
| Support and marketing URLs | Live pages, ideally in both languages |

Screenshots in the Arabic listing should show the app actually running in Arabic. An English screenshot under an Arabic description looks careless and confuses users.

## Privacy and data disclosures

- **Privacy policy URL:** both stores require one. It must be reachable and must describe what the app really collects.
- **Apple privacy details:** the "nutrition label" in App Store Connect, declaring data types collected and whether they are linked to the user or used for tracking.
- **Google Play Data safety form:** a similar declaration in Play Console. Include data collected by SDKs such as analytics, crash reporting and ads, not only your own code.
- **Account deletion:** both stores now expect apps that allow account creation to also let users request deletion of their account and data. Check each store's current policy for the exact requirements, including whether a web link is needed.

## Permissions and justification strings

On iOS, every sensitive permission needs a usage description in `Info.plist`, such as `NSCameraUsageDescription` or `NSLocationWhenInUseUsageDescription`. Write these as honest, specific sentences and localise them so Arabic users see Arabic text in the system prompt. Vague strings like "This app needs your location" are a common reason for rejection.

On Android, remove permissions you do not use, including ones added by plugins, and be ready to justify sensitive ones such as background location in the Play Console declarations.

## Versioning and build commands

Flutter reads both version values from `pubspec.yaml`:

```yaml
# version name + build number
version: 1.2.0+12
```

The part before `+` becomes the version users see; the number after it becomes the Android `versionCode` and the iOS build number. The build number must increase with every upload to either store. Then build the release artefacts:

```bash
flutter build appbundle --obfuscate --split-debug-info=build/symbols
flutter build ipa --obfuscate --split-debug-info=build/symbols
```

Keep the `build/symbols` folder for each release; you will need it to read obfuscated stack traces. The [Flutter iOS deployment guide](https://docs.flutter.dev/deployment/ios) covers uploading the IPA to App Store Connect.

## Testing tracks before production

- **TestFlight** for iOS: internal testers from your team first, then external testers once the build passes beta review.
- **Google Play internal testing**, then closed testing with a wider group of real users.
- Test on real devices in both languages, on a slow network, and with a fresh install as well as an upgrade from the previous version.
- Confirm push notifications, deep links and in-app purchases work with production configuration, not just debug builds.

## Crash reporting and review pitfalls

Integrate crash reporting before the first public build, and upload debug symbols as part of the release process so reports are readable from day one.

When submitting for review, plan for the most common avoidable problems:

- **Demo account:** if the app requires login, provide working reviewer credentials and any instructions in the review notes. A reviewer who cannot log in will reject the build.
- **Placeholder content:** remove test data, "lorem ipsum" and broken links.
- **Payments:** digital goods and features unlocked inside the app are subject to each store's in-app purchase rules. Read Apple's [App Review Guidelines](https://developer.apple.com/app-store/review/guidelines/) and Google's payments policy before deciding how you charge.
- **Backend readiness:** the production API must be live and stable during review.

## Rollout and post-release monitoring

Use a gradual rollout rather than releasing to everyone at once: phased release on the App Store and staged rollout on Google Play. Both let you pause if crash reports or reviews show a problem.

During the first days after release, watch:

1. Crash-free sessions and new crash clusters.
2. API error rates and response times on the server.
3. Store reviews in both languages, and reply where useful.
4. Install, uninstall and sign-up funnels in analytics.

Have a hotfix process ready: a branch strategy, the next build number, and someone who can approve an expedited submission.

## Where to start

Begin with the accounts and signing keys, because they have the longest lead time and are the hardest to fix later. If you are still choosing a stack, our guide on [Flutter or native development](/en/blog/flutter-or-native) may help, and at launch the [software handover checklist](/en/blog/software-handover-checklist) makes sure the client holds every key. If you would like a team that handles the full release cycle, see our [mobile app development service](/en/services/mobile-app-development).
