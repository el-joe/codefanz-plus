Most security problems we find in Laravel applications before launch are not clever attacks. They are defaults nobody changed, a route without an authorization check, an upload folder that is publicly readable, or a `.env` file that once made it into Git. Each is small and easy to fix, and each can expose every record in the database.

This is the checklist we run before any Laravel application goes live. It assumes a recent Laravel version (the examples use Laravel 13) and focuses on the items we most often see missed. It is not a substitute for a professional penetration test on high-risk systems, but it covers the ground a test would otherwise spend its time on.

## Environment, debug and keys

- **`APP_ENV=production` and `APP_DEBUG=false`.** A debug error page shows stack traces, queries and parts of your configuration to anyone who triggers an error. Run `php artisan about` on the server and read the Environment section.
- **A unique `APP_KEY` per environment.** The key encrypts sessions, cookies and anything you store with `Crypt`. Never copy the staging key to production. If a key leaks, rotate it and list the old one in `APP_PREVIOUS_KEYS` so existing encrypted data can still be read.
- **No development tools exposed.** Telescope, debug bars and log viewers must be disabled or behind authentication in production.

## Mass assignment

Never pass `$request->all()` to `create()` or `update()`. Pass validated data only, and keep `$fillable` explicit on models that hold roles, prices, balances or ownership fields:

```php
$order->update($request->validated());
```

In development, make Eloquent fail loudly when it silently drops attributes or lazy loads relationships:

```php
// AppServiceProvider::boot()
Model::shouldBeStrict(! app()->isProduction());
```

## Authorization on every route

Authentication answers "who are you". Authorization answers "may you do this to this record", and it is the check most often missing. Every route that takes a model ID needs a policy check, including API routes, exports and file downloads.

```php
Route::put('/invoices/{invoice}', [InvoiceController::class, 'update'])
    ->can('update', 'invoice');
```

For nested resources, use `scopeBindings()` so `/projects/1/tasks/99` returns 404 when task 99 belongs to another project. Then write a test for each sensitive route that logs in as a different user and expects 403 or 404. We cover the API side in more depth in our [Laravel API design checklist](/en/blog/laravel-api-design-checklist).

<aside data-callout="tip">

**Tip:** Run `php artisan route:list --except-vendor` and go through it line by line. Any route that changes data or returns a record, without `can:` middleware or a `Gate::authorize()` call in its controller, needs a reason.

</aside>

## Rate limiting logins and APIs

Login, password reset, OTP verification and contact forms are the first targets of automated abuse. Limit them by account and by IP address:

```php
// AppServiceProvider::boot()
RateLimiter::for('login', fn (Request $request) => [
    Limit::perMinute(5)->by(Str::lower($request->input('email')).'|'.$request->ip()),
    Limit::perMinute(30)->by($request->ip()),
]);

RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));
```

Then apply `throttle:login` to the routes. If the application sits behind a load balancer or CDN, configure trusted proxies; otherwise every visitor shares the proxy's IP address and one attacker locks everyone out.

## File uploads

Treat every upload as hostile until proven otherwise.

- **Validate by content, not by name.** The `File` rule checks MIME type from the file's content. Never trust the extension or the browser's `Content-Type` alone.
- **Store on a private disk.** In recent Laravel versions the `local` disk lives in `storage/app/private` and is not web-accessible. Serve files through a controller that checks a policy.
- **Let Laravel name the file.** `store()` generates a random name, so a user cannot choose `../` paths or overwrite another file.
- **Be careful with SVG and HTML.** Both can carry scripts. Do not accept them from untrusted users unless you sanitise them.

```php
$request->validate([
    'document' => ['required', File::types(['pdf', 'jpg', 'png'])->max(5 * 1024)],
]);

$path = $request->file('document')->store('documents', 'local');
```

## Sessions and cookies

In `config/session.php` or `.env`:

- `SESSION_SECURE_COOKIE=true`, so cookies are only sent over HTTPS.
- `http_only` stays `true`, so JavaScript cannot read the session cookie.
- `same_site` is `lax` unless you have a specific reason; `none` requires a careful CSRF review.
- A session lifetime that matches the risk. An admin panel does not need a two-week session.

Laravel regenerates the session ID on login when you use its authentication services. If you wrote your own login, call `$request->session()->regenerate()` after authenticating.

## Security headers and CSP

Add a middleware that sets the basic headers on every response:

```php
public function handle(Request $request, Closure $next): Response
{
    Vite::useCspNonce();

    return $next($request)->withHeaders([
        'Content-Security-Policy' => "default-src 'self'; script-src 'self' 'nonce-".Vite::cspNonce()."'; frame-ancestors 'none'",
        'Strict-Transport-Security' => 'max-age=31536000; includeSubDomains',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
    ]);
}
```

Roll out the Content Security Policy as `Content-Security-Policy-Report-Only` first. Analytics scripts, payment widgets and fonts will each need an entry, and you want to find them in reports rather than in a broken checkout.

## Raw queries and output

Eloquent and the query builder bind parameters for you. The risk is in the places where you write SQL yourself:

- Always pass bindings: `whereRaw('lower(email) = ?', [$email])`, never string interpolation.
- Column names cannot be bound. If users choose a sort column, check it against an allow-list before passing it to `orderBy()`.
- Search the Blade views for `{!! !!}`. Each one outputs unescaped HTML and needs a reason.

## Secrets out of Git

`.env` must be in `.gitignore`, and it must never have been committed. Check the history, not only the current tree; a secret-scanning tool such as gitleaks does this quickly. If a secret was ever committed, deleting the file is not enough: rotate the key at the provider. If you need to share environment files, `php artisan env:encrypt` produces an encrypted copy that is safe to commit, with the key kept elsewhere.

## Dependencies

Run `composer audit` and `npm audit --omit=dev` in CI, and fail the build on known vulnerabilities in production dependencies. Plan time for upgrades after launch; a framework version that no longer receives security fixes is a risk on its own.

## Backups and a restore drill

A backup that was never restored is a hope, not a backup. Before launch, back up the database and uploaded files to a separate account or provider, then restore both to a fresh server and log in. Write down how long it took. Repeat the drill on a schedule, as part of your [after-launch maintenance plan](/en/blog/after-launch-maintenance-plan).

## Logs without personal data

Logs are copied to error trackers, shared in chat and kept for months. Keep them free of passwords, tokens, card data and unnecessary personal details:

- Log IDs, not names, emails or phone numbers.
- Do not log full request bodies on login, payment or upload routes.
- Mark sensitive function arguments with PHP's `#[\SensitiveParameter]` attribute so they are redacted from stack traces.
- Configure your error tracker to scrub fields such as `password`, `token` and `authorization`.

What the law requires for personal data depends on where you and your users are; a lawyer should confirm that part.

## Where to start

- [ ] `APP_DEBUG=false`, `APP_ENV=production`, unique `APP_KEY`
- [ ] Validated data only; explicit `$fillable`
- [ ] A policy check on every route that touches a record, with tests
- [ ] Rate limits on login, OTP, password reset and the API
- [ ] Uploads validated by content, stored privately, served through a policy
- [ ] Secure, HTTP-only session cookies
- [ ] Security headers, with CSP in report-only mode first
- [ ] Bound parameters and allow-listed sort columns
- [ ] No secrets in Git history
- [ ] `composer audit` and `npm audit` in CI
- [ ] A tested restore
- [ ] Logs free of personal data and secrets

If you would like a second pair of eyes on an application before launch, our [web development](/en/services/web-development) team runs this review on every project we ship.
