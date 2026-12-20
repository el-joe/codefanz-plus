Push notifications look like a one-afternoon task: add the Firebase package, send a test message, done. The trouble starts in production. The permission prompt appears on first launch and most people refuse it. Tokens go stale and the server keeps sending to devices that no longer exist. A tap opens the home screen instead of the order it was about. And an Arabic-speaking customer receives an English message because the text was built on the wrong side.

This guide covers how we set up push notifications in Flutter with Firebase Cloud Messaging (FCM) and a Laravel backend. The examples use the `firebase_messaging` plugin with Flutter 3 and Dart 3, and FCM's HTTP v1 API on the server.

## Ask for permission at the right moment

On iOS, an app must ask before it can show notifications. On Android 13 and later, the `POST_NOTIFICATIONS` runtime permission works the same way: the user sees a system dialog, and if they refuse, asking again is not straightforward. Older Android versions grant it at install time.

The worst moment to ask is the first launch. The best moment is right after an action that makes the value obvious: placing an order, booking an appointment, following a seller. Show a short screen in your own design first ("Want to know when your order ships?"), and only trigger the system prompt if they agree.

```dart
Future<bool> askForPushPermission() async {
  final settings = await FirebaseMessaging.instance.requestPermission(
    alert: true,
    badge: true,
    sound: true,
  );

  return settings.authorizationStatus == AuthorizationStatus.authorized ||
      settings.authorizationStatus == AuthorizationStatus.provisional;
}
```

On Android 13+, `requestPermission()` shows the `POST_NOTIFICATIONS` dialog, so make sure the permission is declared in `AndroidManifest.xml`. On iOS you can also pass `provisional: true`, which delivers notifications quietly to the notification centre without a prompt; it suits apps whose messages are useful but not urgent.

If the user declined, do not ask on every launch; show a small note with a link to the system settings instead.

## Device tokens and their lifecycle

FCM identifies an app install by a registration token. Treat it like an address that can change at any time.

- **Get it after permission is granted**, with `getToken()`, and send it to your backend together with the platform, app version and the user's chosen language.
- **Listen for refreshes** with `onTokenRefresh`. Tokens change after a restore, a reinstall, or when Firebase rotates them.
- **Store one row per device, not one per user.** A customer with a phone and a tablet has two tokens, and both should receive the message.
- **Remove it on sign-out.** Otherwise the next person to sign in on a shared device receives the previous user's notifications.

```dart
Future<void> registerDevice(ApiClient api) async {
  final messaging = FirebaseMessaging.instance;
  final token = await messaging.getToken();
  if (token != null) await api.saveDevice(token);

  messaging.onTokenRefresh.listen(api.saveDevice);
}

Future<void> signOut(ApiClient api) async {
  final token = await FirebaseMessaging.instance.getToken();
  if (token != null) await api.deleteDevice(token);
  await FirebaseMessaging.instance.deleteToken();
  // then clear the API token and local state
}
```

On the Laravel side, a `devices` table with a unique index on `token` keeps this simple. Because the token is unique, `updateOrCreate` moves a token to the new user when someone else signs in on the same phone:

```php
public function store(Request $request): Response
{
    $data = $request->validate([
        'token' => ['required', 'string', 'max:4096'],
        'platform' => ['required', 'in:ios,android'],
        'locale' => ['required', 'in:ar,en'],
    ]);

    Device::updateOrCreate(
        ['token' => $data['token']],
        [...$data, 'user_id' => $request->user()->id, 'last_seen_at' => now()],
    );

    return response()->noContent();
}
```

When FCM answers a send with an `UNREGISTERED` error, the token is dead: delete the row. Prune devices not seen for a few months as well.

## Notification messages and data messages

FCM has two kinds of payload, and mixing them up explains most "it works on my phone" bugs.

| | Notification message | Data message |
| --- | --- | --- |
| Payload | `notification` with title and body | `data` with your own keys only |
| App in background or terminated | The system shows it; your code runs only when tapped | Your background handler runs, with limits |
| App in foreground | Delivered to `onMessage`; not shown automatically on Android | Delivered to `onMessage` |
| Reliability on iOS | Good | Treated as a background update; can be throttled or delayed |

For user-facing messages, we send a notification message with a small `data` block for routing. Data-only messages are for silent work such as refreshing a cache, and should never carry anything the user must see. Note that all values in `data` must be strings.

## Foreground, background and terminated

Handle each state on purpose.

- **Foreground.** `FirebaseMessaging.onMessage` fires. On iOS, `setForegroundNotificationPresentationOptions(alert: true, badge: true, sound: true)` lets the system show the banner. On Android, nothing is shown unless you display it yourself, usually with `flutter_local_notifications` and a notification channel of the right importance.
- **Background.** Register a handler with `FirebaseMessaging.onBackgroundMessage`. It must be a top-level function annotated with `@pragma('vm:entry-point')`, it runs in its own isolate, and it cannot touch your UI. Keep it short.
- **Tapped.** `FirebaseMessaging.onMessageOpenedApp` fires when a tap brings a backgrounded app forward. When the tap launched the app from a terminated state, read the message with `getInitialMessage()` once at startup.

<aside data-callout="warning">

**Warning:** If the user force-stops an Android app from system settings, it will not receive messages until it is opened again. That is platform behaviour, not a bug in your code.

</aside>

## Opening the right screen

Every notification should land on the screen it talks about. Put a type and an identifier in the `data` block and translate them into a route in one place:

```dart
void openFromMessage(RemoteMessage message) {
  final data = message.data;
  final route = switch (data['type']) {
    'order' => '/orders/${data['order_id']}',
    'chat' => '/chats/${data['thread_id']}',
    _ => '/notifications',
  };
  router.go(route);
}

Future<void> setUpMessageTaps() async {
  final initial = await FirebaseMessaging.instance.getInitialMessage();
  if (initial != null) openFromMessage(initial);
  FirebaseMessaging.onMessageOpenedApp.listen(openFromMessage);
}
```

Here `router` is a `go_router` instance, but the idea works with any navigator. Call `setUpMessageTaps()` after the app has restored the session, or the deep link will land on the sign-in screen and be lost. If the target no longer exists or is no longer visible to the user, the screen should handle "not found" gracefully.

## Send the text in the user's language

The device cannot translate a notification it receives while the app is closed, so the server must send the final text. That is why we store `locale` on each device row and render the message per device:

```php
foreach ($user->devices as $device) {
    $message = [
        'token' => $device->token,
        'notification' => [
            'title' => __('notifications.order_shipped.title', [], $device->locale),
            'body' => __('notifications.order_shipped.body', ['number' => $order->number], $device->locale),
        ],
        'data' => ['type' => 'order', 'order_id' => (string) $order->id],
    ];

    // POST ['message' => $message] to FCM's HTTP v1 messages:send endpoint,
    // or send it through the Firebase Admin SDK for PHP (kreait/firebase-php).
}
```

Send from a queued job, not from the request that triggered it, and update the stored locale whenever the user changes language in the app. For keeping Arabic and English copy in step, see our article on [bilingual content strategy](/en/blog/bilingual-content-strategy).

## Testing

- **Start with the Firebase console.** Its test message goes to a single token and confirms the setup before your backend is involved.
- **Test every state.** Foreground, background, terminated, signed out, and permission denied, on both platforms.
- **Use real devices.** For iOS, test on a real iPhone with your production APNs configuration before release. `xcrun simctl push` is useful on the simulator for checking tap handling with a local payload.
- **Check the language.** Switch the app to Arabic, send a message, and confirm both the text and the screen it opens.

<aside data-callout="tip">

**Tip:** Log the FCM message ID and the device row ID for each send. When a customer says "I never got it", you can tell whether the server sent it at all.

</aside>

## Where to start

Move the permission prompt to a moment that explains itself, store tokens per device with their locale, delete them on sign-out and on `UNREGISTERED`, and make every notification open its own screen. For the release side (push capability, APNs key), see our [app store release checklist](/en/blog/app-store-release-checklist). If you are planning a Flutter app and want notifications done properly from the start, our [mobile app development](/en/services/mobile-app-development) team can help, or you can [request a free estimate](/en/quote).
