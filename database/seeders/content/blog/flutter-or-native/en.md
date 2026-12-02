Almost every mobile project we scope starts with the same question: Flutter or native? It sounds like a technology choice, but it is really a decision about your product, your team and the next few years of maintenance. Pick well and nobody thinks about the framework again. Pick badly and you spend months working against it.

This guide doesn't crown a winner. It sets out what each option is good at, where each one gets painful, and the questions that usually settle the matter for a specific app.

## What Flutter is good at

Flutter is Google's UI toolkit. You write the app in Dart and Flutter draws every pixel itself instead of wrapping the platform's native widgets. Most of its strengths follow from that design.

### One codebase for iOS and Android

Business logic, screens, navigation, validation and API clients are written once. In practice you still touch platform folders (signing, permissions, push notification setup, store metadata), but the product itself lives in one place. For most business apps (booking, ordering, HR self-service, field operations, customer portals) that substantially reduces the code you build, test and keep in sync.

### Consistent, custom UI

Because Flutter renders its own widgets, a screen looks the same on a three-year-old Android phone and a new iPhone. That suits brands with a strong design system that want an identical experience everywhere. It suits less well an app that has to feel exactly like a stock iOS app down to every system control, though Flutter's Cupertino widgets cover a lot of that ground.

### Fast iteration

Hot reload lets a developer change a layout or a piece of logic and see it in the running app within a second or two, with the app's state kept. Over a project of several months, that tight loop adds up, especially in the polishing phase where designers and developers go back and forth on details.

## When native is the better call

Native means Swift (with SwiftUI or UIKit) on iOS and Kotlin (with Jetpack Compose or Views) on Android: two codebases, each using the platform's own tools. It is the stronger option when:

- **The app is mostly platform features.** Camera pipelines, background audio, Bluetooth accessories, advanced health or fitness data — if most of your screens are thin wrappers around OS capabilities, a cross-platform layer adds indirection without saving much.
- **You need deep OS integration.** Home screen widgets, Apple Watch and Wear OS apps, App Clips, share extensions, CarPlay and Android Auto are built with native tooling. Flutter apps can ship them, but those parts are still written in Swift or Kotlin.
- **AR or heavy graphics are central.** ARKit and ARCore are native-first. If augmented reality is the product rather than a side feature, start native.
- **You need new OS features on day one.** Native teams can adopt a new iOS or Android API as soon as it ships. Flutter usually follows through plugins, sometimes later.
- **Your team is already native.** A small, experienced team of Swift and Kotlin developers will often move faster in what they know than in a new language and framework.

## Platform channels: native where it counts

Choosing Flutter doesn't lock you out of native code. Platform channels let Dart call into Swift or Kotlin and get a result back, so the screens that are ordinary forms and lists stay in Flutter while one sensitive integration is written natively.

```dart
import 'package:flutter/services.dart';

class DeviceInfoChannel {
  static const _channel = MethodChannel('app.example/device');

  Future<int?> batteryLevel() async {
    try {
      return await _channel.invokeMethod<int>('getBatteryLevel');
    } on PlatformException {
      return null; // Native side failed or is not implemented.
    }
  }
}
```

The native side registers a handler for the same channel name and answers `getBatteryLevel`. The official guide on [platform channels](https://docs.flutter.dev/platform-integration/platform-channels) covers both sides. Before writing your own, check whether a well-maintained plugin already exists. Most common needs (maps, location, camera, payments SDKs, push notifications) are covered.

For a product like [delivery-plus](/en/portfolio/delivery-plus), a ride-hailing and goods delivery platform, the hard parts are maps, live location and notifications. That's exactly the area to audit early: list each device capability, find the plugin or plan the channel, and prototype the riskiest one before committing.

## Team skills and hiring

The framework you choose is also a hiring decision.

- **Flutter** needs Dart developers. Dart is easy to pick up for anyone who knows Java, Kotlin, C# or TypeScript, and one team can own both platforms. You still want at least one person comfortable opening Xcode and Android Studio when signing or a native SDK misbehaves.
- **Native** needs two skill sets. That means either two developers (or two teams) or rare people who are strong in both. Features have to be built, reviewed and tested twice, and the two apps tend to drift unless someone actively keeps them aligned.

Ask who will maintain the app in two years, not just who builds version one.

## Long-term maintenance

Every app needs yearly attention: new OS versions, store policy changes, new screen sizes, deprecated APIs. With native, that work happens per platform. With Flutter, you upgrade the framework and your plugins, then fix what changed. It's usually one job instead of two, but you depend on the plugins you chose being maintained. Prefer plugins published by the Flutter team or with clear, active maintenance, and keep the list short.

## Web and desktop are a bonus, not a reason

Flutter can also target web, Windows, macOS and Linux. That's useful for an internal admin tool or a kiosk app. It's rarely a good reason to choose Flutter for a public website, where load time, SEO and accessibility usually favour a regular web stack. Pick Flutter for the mobile app on its own merits. Treat the other targets as an option you might use later.

## Arabic and RTL support

Both options handle right-to-left layouts well when you build them correctly from the start. SwiftUI and Jetpack Compose mirror layouts using leading/trailing and start/end. Flutter does the same with directional widgets and switches direction from the active locale. In every stack, the work that matters is the same: use start/end instead of left/right, mirror directional icons, format numbers and dates per locale, and test every screen in Arabic. We go through the Flutter side in detail in [building Arabic RTL apps in Flutter](/en/blog/building-rtl-apps-in-flutter).

## A quick decision table

| Criterion | Leans Flutter | Leans native |
| --- | --- | --- |
| Type of app | Business, commerce, content, forms and lists | Platform-heavy: AR, media pipelines, hardware |
| Platforms | iOS and Android with one feature set | One platform first, or very different per platform |
| UI | Custom brand design, identical everywhere | Strict platform look and system controls |
| OS extensions | Few, can be written natively as add-ons | Widgets, watch apps, extensions are core |
| Team | One team, mixed backgrounds | Existing Swift and Kotlin specialists |
| Budget for maintenance | One codebase to keep current | Can fund two parallel tracks |

If most of your answers land in one column, you have your answer. If they split, look at the riskiest native feature and prototype it in Flutter first. That usually settles it within a week.

## The alternatives, briefly

Flutter and native aren't the only paths. **React Native** lets teams with a strong JavaScript and React background share code across platforms using native UI components. **Kotlin Multiplatform** shares business logic (and increasingly UI) in Kotlin while keeping native UI where you want it. Each has trade-offs that depend on your team. The questions above (platform depth, team skills, maintenance) apply to them in the same way.

## Where to start

Write down your must-have device features, your target platforms, and who will maintain the app. That list usually decides the framework more reliably than any benchmark. Employee self-service, like the Flutter app that sits alongside the web dashboard in the [hrm-plus HR platform](/en/portfolio/hrm-plus), is a typical example of the forms-lists-and-notifications kind of app where a single codebase pays off. If you'd like a second opinion on your list, our [mobile app development](/en/services/mobile-app-development) team is happy to help, or you can [request a free estimate](/en/quote).
