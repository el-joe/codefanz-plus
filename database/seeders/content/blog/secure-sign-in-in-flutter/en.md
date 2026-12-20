Sign-in in a mobile app is usually built twice. The first version works: an email field, a password field, a token saved somewhere, and every request carries it. The second version comes after someone asks the awkward questions. Where exactly is the token stored? What happens when a phone is lost? Can a user sign out of the tablet they left at their old job? Is the token in the crash reports?

This article describes how we build secure sign-in in Flutter against a Laravel API that uses Sanctum, so the second version is the first one. It covers per-device tokens, storage, expiry, two-step verification, biometrics, logging, and certificate pinning.

## One personal access token per device

Sanctum's personal access tokens suit mobile apps well. The app sends credentials once, receives a token, and sends it as a bearer token afterwards. The important decision is to issue one token per device and name it after the device, so each one can be listed and revoked on its own.

```php
public function store(Request $request): JsonResponse
{
    $data = $request->validate([
        'email' => ['required', 'email'],
        'password' => ['required', 'string'],
        'device_name' => ['required', 'string', 'max:100'],
    ]);

    $user = User::where('email', $data['email'])->first();

    if (! $user || ! Hash::check($data['password'], $user->password)) {
        throw ValidationException::withMessages(['email' => __('auth.failed')]);
    }

    if ($user->hasEnabledTwoFactorAuthentication()) {
        $challenge = Str::random(40);
        Cache::put("login-challenge:{$challenge}", [$user->id, $data['device_name']], now()->addMinutes(5));

        return response()->json(['two_factor' => true, 'challenge' => $challenge]);
    }

    $token = $user->createToken($data['device_name'], ['*'], now()->addDays(30));

    return response()->json(['token' => $token->plainTextToken]);
}
```

`hasEnabledTwoFactorAuthentication()` comes from Fortify's `TwoFactorAuthenticatable` trait; use your own check if you do not use Fortify. Put the route behind a rate limiter, for example `->middleware('throttle:5,1')`, so passwords cannot be guessed at speed.

Sanctum stores only a SHA-256 hash of each token, so a database leak does not hand out working tokens. The plain text exists once, in this response.

## Store the token in the Keychain or Keystore

`SharedPreferences` and plain files are not the place for a token. On a rooted or jailbroken phone, or through a careless backup, they are readable. `flutter_secure_storage` stores values in the iOS Keychain and uses the Android Keystore to encrypt them.

```dart
const storage = FlutterSecureStorage(
  iOptions: IOSOptions(
    accessibility: KeychainAccessibility.first_unlock_this_device,
  ),
);

Future<void> saveToken(String token) =>
    storage.write(key: 'api_token', value: token);

Future<String?> readToken() => storage.read(key: 'api_token');

Future<void> clearToken() => storage.delete(key: 'api_token');
```

`first_unlock_this_device` keeps the token readable for background work after the phone has been unlocked once, and stops it from moving to another device through a backup.

One iOS detail catches many teams: Keychain items survive uninstalling the app. A user who deletes the app and reinstalls it may find themselves still signed in. We keep a flag in `SharedPreferences` (which is removed on uninstall) and, if it is missing at startup, call `storage.deleteAll()` before anything else.

## Expiry and sign-out everywhere

A token without an expiry is a permanent key. Give tokens a lifetime, either per token as above or globally with the `expiration` option in `config/sanctum.php`, and schedule `php artisan sanctum:prune-expired --hours=24` to clean up old rows.

In the app, treat any `401` response as "signed out": clear the stored token, reset local state, and return to the sign-in screen. One interceptor in your HTTP client does this for every request.

On the server, provide three ways to end access:

- **Sign out of this device:** `$request->user()->currentAccessToken()->delete();`
- **Sign out everywhere:** `$request->user()->tokens()->delete();`, which you should also run when the password changes.
- **A device list:** show tokens with their name and `last_used_at`, and let the user revoke any one of them. This is the feature people need after losing a phone.

## Two-step verification

When two-step verification is enabled, the password alone should not produce a token. The login endpoint above returns a short-lived challenge instead. The app then shows a code screen and sends the challenge and the code to a second endpoint, which:

1. Reads the challenge from the cache and fails if it has expired.
2. Checks the code with the same TOTP logic your web login uses (Fortify's `TwoFactorAuthenticationProvider` if you use Fortify), and accepts a recovery code as an alternative.
3. Deletes the challenge, then issues the device token.

Rate-limit this endpoint separately; a six-digit code is easy to brute force without a limit. Make sure the code field accepts Arabic-Indic digits and converts them before sending, because users typing on an Arabic keyboard will enter them.

<aside data-callout="info">

**Info:** SMS codes are better than nothing but weaker than an authenticator app. If you must use SMS, keep codes short-lived, single-use and rate-limited per number.

</aside>

## Biometrics unlock the app; they do not sign in

Face ID and fingerprint prompts feel like authentication, but in this design they are a local lock. The `local_auth` plugin asks the operating system whether the person holding the phone passed a biometric check, and your app decides whether to continue. The server never learns anything from it.

That is useful: you can ask for a fingerprint before showing a wallet balance or after the app has been in the background for a while, without making people retype passwords. It is not a replacement for the token, and you should never send a "biometric passed" flag to the server as proof of identity. A modified app can send whatever it wants.

```dart
final auth = LocalAuthentication();

Future<bool> unlockApp() async {
  if (!await auth.isDeviceSupported()) return true; // fall back to the token alone
  return auth.authenticate(localizedReason: 'Confirm it is you to open your account');
}
```

Pass the reason text through your localisation, so Arabic users see an Arabic prompt.

## Never log tokens

Tokens leak through logs far more often than through clever attacks. Check every place a request can be written down:

- **HTTP client logging.** If you use Dio's `LogInterceptor`, set `requestHeader: false`, and only add the interceptor in debug builds.
- **Crash and error reporting.** Scrub the `Authorization` header and any response body that contains a token.
- **Server logs and proxies.** Do not log request headers on API routes; check what your load balancer and error tracker record.
- **Analytics.** Never attach the token, or anything derived from it, to events.

<aside data-callout="warning">

**Warning:** Never put the token in a URL, even for a quick download link. URLs end up in server access logs, proxies and browser history. Use a short-lived signed URL from Laravel instead.

</aside>

## Certificate pinning: what it costs

Pinning makes the app trust only your server's certificate or public key, rather than any certificate signed by a trusted authority. It protects against interception on devices where an attacker has installed their own root certificate.

The cost is operational. When the certificate or key changes, every installed copy of the app that does not know the new pin stops working until it is updated, and many users update late. To pin safely you need to pin the public key rather than the certificate, ship at least one backup pin, coordinate renewals with whoever manages TLS, and have a plan if a key must be replaced in an emergency.

Our rule: banking, payments, health records and apps that handle government IDs are worth that cost. A typical store or booking app with a correctly configured HTTPS API is not. Get the basics in this article right first; they prevent far more incidents. Our [API design checklist](/en/blog/laravel-api-design-checklist) covers the server side of those basics.

## Where to start

- Issue one named Sanctum token per device, with an expiry.
- Move the token to `flutter_secure_storage` and clear it on reinstall.
- Handle `401` globally, and add "sign out everywhere" and a device list.
- Gate token issuing behind two-step verification when enabled.
- Use biometrics as an app lock only.
- Search your logs for `Bearer` today.

If you want a review of an existing app's sign-in flow, our [mobile app development](/en/services/mobile-app-development) team does this regularly, and you can [get in touch](/en/contact) any time.
