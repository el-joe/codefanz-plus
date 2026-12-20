Putting a Next.js front end in front of a Laravel API is a common split: Laravel keeps the data, business rules, queues and admin tools, and Next.js handles rendering, routing and the parts of the interface that need to feel fast. The split is sound. Most of the pain comes from the seam between the two: authentication that works locally but not in production, CSRF errors on every form, personalised pages served to the wrong user from a cache, and server components that call the API as nobody.

This article describes the setup we use on bilingual projects with the Next.js App Router and Laravel Sanctum. It covers how the browser talks to Laravel, when to use tokens instead of cookies, how server and client components each get the session, locale routing with Arabic and English, caching rules and error handling.

## One origin: proxy the API through Next.js

Sanctum's SPA authentication uses Laravel's normal session cookie plus CSRF protection. It is the safest option for a browser, because the session cookie is `HttpOnly` and no token ever sits in JavaScript. It works best when the browser sees a single origin.

The simplest way to get one is a rewrite in Next.js. The browser calls `/backend/...` on the Next.js domain, and Next.js forwards the request to Laravel:

```ts
// next.config.ts
import type { NextConfig } from 'next';

const nextConfig: NextConfig = {
  async rewrites() {
    return [
      { source: '/backend/:path*', destination: `${process.env.LARAVEL_URL}/:path*` },
    ];
  },
};

export default nextConfig;
```

Laravel's cookies are now set on the Next.js domain, so there is no cross-site cookie configuration and no CORS. On the Laravel side:

- Call `$middleware->statefulApi()` in `bootstrap/app.php` so API routes accept the session cookie.
- Set `SANCTUM_STATEFUL_DOMAINS` to the public domain of the Next.js site. Sanctum decides whether a request is "first-party" from its `Origin` or `Referer` header, which the browser sets to that domain.
- Leave `SESSION_DOMAIN` empty and set `SESSION_SECURE_COOKIE=true` in production.
- Configure trusted proxies. Every request now arrives from the Next.js server, and without this your rate limits and logs see one IP address for all users.

### The login flow in the browser

The browser first asks for a CSRF cookie, then posts the credentials, then sends the `X-XSRF-TOKEN` header on every state-changing request:

```ts
// lib/api.ts (client side)
function xsrfToken(): string {
  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
  return match ? decodeURIComponent(match[1]) : '';
}

export async function api(path: string, init: RequestInit = {}): Promise<Response> {
  return fetch(`/backend${path}`, {
    ...init,
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-XSRF-TOKEN': xsrfToken(),
      ...init.headers,
    },
  });
}

export async function login(email: string, password: string) {
  await api('/sanctum/csrf-cookie');
  return api('/login', { method: 'POST', body: JSON.stringify({ email, password }) });
}
```

The `Accept: application/json` header matters: without it, Laravel answers validation and authentication failures with redirects instead of JSON.

## When to use tokens instead

Cookie-based SPA authentication is for browsers on your own domain. Use Sanctum API tokens instead when:

- **The client is a mobile app.** A Flutter app has no browser cookie jar to share, and it should keep its token in the platform's secure storage. Our guide to [secure sign-in in Flutter](/en/blog/secure-sign-in-in-flutter) covers that side.
- **The client is another server** or a third-party integration.
- **The front end and API cannot share a site.** If they live on unrelated domains, cookies become fragile, and tokens held server-side by Next.js are the cleaner option.

The same Laravel routes can serve both: `auth:sanctum` accepts either a valid session from a stateful domain or a bearer token. Do not store tokens in `localStorage` for a web app; any script injected into the page can read them.

## Server components and the session

A server component runs on the Next.js server, not in the browser, so it does not send the user's cookies by itself. Forward them explicitly, and set the `Referer` so Sanctum treats the request as first-party:

```ts
// lib/server-api.ts
import 'server-only';
import { cookies } from 'next/headers';

export async function serverApi(path: string, locale: string): Promise<Response> {
  const cookieStore = await cookies();

  return fetch(`${process.env.LARAVEL_URL}${path}`, {
    headers: {
      Accept: 'application/json',
      'Accept-Language': locale,
      Cookie: cookieStore.toString(),
      Referer: process.env.APP_URL!, // the public URL of the Next.js site
    },
    cache: 'no-store',
  });
}
```

Keep this to reads. Mutations belong in client components that call through the proxy with the CSRF header, or in server actions that forward both the cookies and the `X-XSRF-TOKEN` value. Never send these cookies to any host other than your own API.

<aside data-callout="warning">

**Warning:** If a server-side request reaches Laravel without the session, the API correctly returns 401. Teams then "fix" it by making the endpoint public. Check the forwarded cookies first.

</aside>

## Locale routing and RTL

For bilingual sites we put the locale in the URL: `/ar/...` and `/en/...`. Each language gets its own indexable URLs, which is what search engines need, as explained in [technical SEO for bilingual websites](/en/blog/technical-seo-for-bilingual-websites).

```tsx
// app/[locale]/layout.tsx
import { notFound } from 'next/navigation';

export default async function LocaleLayout({
  children,
  params,
}: {
  children: React.ReactNode;
  params: Promise<{ locale: string }>;
}) {
  const { locale } = await params;
  if (!['ar', 'en'].includes(locale)) notFound();

  return (
    <html lang={locale} dir={locale === 'ar' ? 'rtl' : 'ltr'}>
      <body>{children}</body>
    </html>
  );
}
```

The root `/` redirects to a locale in `proxy.ts` (the file Next.js 16 uses in place of `middleware.ts`), based on a saved preference cookie or the `Accept-Language` header. Send the locale to Laravel on every request, as in `serverApi` above, and have a Laravel middleware call `App::setLocale()` from it. Validation messages, emails and notifications then arrive in the right language. Write styles with logical properties so the same components work in both directions; see [CSS logical properties for RTL](/en/blog/css-logical-properties-for-rtl).

## Caching rules for personalised data

Next.js can cache fetches and rendered output, and a CDN in front of it can cache responses. Both are excellent for public pages and dangerous for anything that depends on the user.

- **Public data** (articles, product listings, service pages) can be cached and revalidated on a timer or on demand when content changes in Laravel.
- **Personalised data** (the account page, cart, orders, dashboards) is fetched with `cache: 'no-store'`. Reading `cookies()` makes a route dynamic, which is the behaviour you want there.
- **Keep the two apart.** Do not read cookies inside a cached function or component, and do not mix user data into a cached layout. Render the personalised part separately, inside its own `Suspense` boundary.
- **Make Laravel explicit.** Send `Cache-Control: private, no-store` on authenticated API responses, so no proxy between the two stores them.

When in doubt, treat a response as personal. A cache miss costs a few milliseconds; serving one customer's order history to another costs far more.

## Errors and 401 handling

Decide once how each status code is handled, and do it in the two API helpers instead of in every component:

- **401:** the session has expired. In a server component, `redirect()` to `/${locale}/login`. In the browser, send the user to the login page and keep the page they were on as a return path.
- **419:** the CSRF token is stale. Request `/sanctum/csrf-cookie` again and retry the request once.
- **403:** the user is signed in but not allowed. Show a clear "no access" page; do not send them to login.
- **422:** read the `errors` object Laravel returns and show each message next to its field.
- **5xx and network errors:** let the route's `error.tsx` boundary render a retry option, and log the request ID.

## Where to start

- Add the `/backend` rewrite, `statefulApi()`, the stateful domain and trusted proxies.
- Build the two helpers, one for the browser and one for server components, with error handling in both.
- Put the locale in the URL and pass it to Laravel on every request.
- Mark every personalised fetch `no-store`, and send `private, no-store` from Laravel.
- Use API tokens only for mobile apps and other non-browser clients.

If you are planning a Next.js and Laravel project and want help with the architecture, our [web development](/en/services/web-development) team builds this setup regularly.
