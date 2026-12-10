#!/usr/bin/env python3
"""Mostaql watcher: new development projects → CodeFanz (signed ingest) → AI analysis + email + n8n.

Fetches https://mostaql.com/projects?category=development&sort=latest with Playwright (headless Chromium), parses it
with mostaql_parser (standard library), opens the detail page of each new project for the budget, duration, skills and
full description, remembers what it has seen in SQLite and POSTs new projects to Laravel, HMAC-signed. A project is
marked delivered only after Laravel answers 2xx; failed deliveries are retried on the next cycle. When Laravel stays
unreachable (or NOTIFY_DIRECT_EMAIL=true) new projects are emailed directly over SMTP. Optional n8n webhook.

Run modes:
  .venv/bin/python mostaql_watcher.py            daemon: one check every POLL_INTERVAL seconds (+ jitter)
  .venv/bin/python mostaql_watcher.py --once     one check, then exit (cron / Laravel scheduler fallback)
A file lock makes sure only one instance runs at a time; a second one exits immediately with status 0.
Configuration: tools/mostaql-watcher/.env (see .env.example). See README.md.
"""

from __future__ import annotations

import argparse
import fcntl
import hashlib
import hmac
import json
import logging
import os
import random
import signal
import smtplib
import sqlite3
import ssl
import sys
import threading
import time
import uuid
from datetime import datetime, timezone
from email.message import EmailMessage
from email.utils import formataddr, make_msgid
from html import escape
from pathlib import Path
from typing import Any
from urllib import error as urlerror
from urllib import request as urlrequest

import mostaql_parser as parser

VERSION = "1.0.0"
HERE = Path(__file__).resolve().parent
DEFAULT_LIST_URL = "https://mostaql.com/projects?category=development&sort=latest"
DEFAULT_UA = "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36"
MIN_INTERVAL = 30
MAX_BACKOFF = 1800
BATCH_SIZE = 50

log = logging.getLogger("mostaql-watcher")
stop_event = threading.Event()


# --------------------------------------------------------------------------------------------------- configuration

def load_env_file(path: Path) -> dict[str, str]:
    values: dict[str, str] = {}
    if not path.is_file():
        return values
    for line in path.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        value = value.strip()
        if len(value) >= 2 and value[0] == value[-1] and value[0] in "'\"":
            value = value[1:-1]
        values[key.strip()] = value
    return values


class Config:
    def __init__(self, env: dict[str, str]) -> None:
        get = lambda key, default="": os.environ.get(key, env.get(key, default)).strip()  # noqa: E731
        flag = lambda key, default: get(key, "true" if default else "false").lower() in ("1", "true", "yes", "on")  # noqa: E731
        self.list_url = get("MOSTAQL_LIST_URL", DEFAULT_LIST_URL)
        self.interval = max(MIN_INTERVAL, int(get("POLL_INTERVAL", "60") or 60))
        self.detail_fetch = flag("DETAIL_FETCH", True)
        self.max_details = max(0, int(get("MAX_DETAILS_PER_CYCLE", "10") or 10))
        self.detail_delay = max(1.0, float(get("DETAIL_DELAY_SECONDS", "3") or 3))
        self.user_agent = get("USER_AGENT", DEFAULT_UA)
        self.headless = flag("HEADLESS", True)
        self.nav_timeout = max(10, int(get("NAV_TIMEOUT_SECONDS", "45") or 45)) * 1000
        self.ingest_url = get("LARAVEL_INGEST_URL")
        self.heartbeat_url = get("LARAVEL_HEARTBEAT_URL") or (self.ingest_url.rsplit("/", 1)[0] + "/heartbeat" if self.ingest_url else "")
        self.secret = get("LARAVEL_SECRET")
        self.http_timeout = max(5, int(get("LARAVEL_TIMEOUT_SECONDS", "30") or 30))
        self.verify_tls = flag("LARAVEL_VERIFY_TLS", True)
        self.direct_email = flag("NOTIFY_DIRECT_EMAIL", False)
        self.direct_email_after = max(1, int(get("DIRECT_EMAIL_AFTER_MINUTES", "15") or 15))
        self.smtp_host = get("SMTP_HOST")
        self.smtp_port = int(get("SMTP_PORT", "587") or 587)
        self.smtp_user = get("SMTP_USER")
        self.smtp_pass = get("SMTP_PASS")
        self.smtp_from = get("SMTP_FROM") or self.smtp_user
        self.smtp_to = [address.strip() for address in get("SMTP_TO").split(",") if address.strip()]
        self.smtp_starttls = flag("SMTP_STARTTLS", True)
        self.smtp_ssl = flag("SMTP_SSL", False)
        self.n8n_url = get("N8N_WEBHOOK_URL")
        self.n8n_secret = get("N8N_SECRET")
        state_dir = Path(get("STATE_DIR", str(HERE / "state")))
        self.state_dir = state_dir if state_dir.is_absolute() else HERE / state_dir
        self.log_level = get("LOG_LEVEL", "INFO").upper()

    @property
    def smtp_configured(self) -> bool:
        return bool(self.smtp_host and self.smtp_from and self.smtp_to)


# --------------------------------------------------------------------------------------------------- state (SQLite)

class State:
    def __init__(self, path: Path) -> None:
        path.parent.mkdir(parents=True, exist_ok=True)
        self.db = sqlite3.connect(str(path))
        self.db.execute("PRAGMA journal_mode=WAL")
        self.db.executescript(
            """
            CREATE TABLE IF NOT EXISTS projects (
                id INTEGER PRIMARY KEY,
                first_seen TEXT NOT NULL,
                payload TEXT,
                posted_ok INTEGER NOT NULL DEFAULT 0,
                posted_at TEXT,
                attempts INTEGER NOT NULL DEFAULT 0,
                emailed INTEGER NOT NULL DEFAULT 0,
                baseline INTEGER NOT NULL DEFAULT 0
            );
            CREATE TABLE IF NOT EXISTS meta (key TEXT PRIMARY KEY, value TEXT);
            """
        )
        self.db.commit()

    def get(self, key: str) -> str | None:
        row = self.db.execute("SELECT value FROM meta WHERE key = ?", (key,)).fetchone()
        return row[0] if row else None

    def set(self, key: str, value: str | None) -> None:
        if value is None:
            self.db.execute("DELETE FROM meta WHERE key = ?", (key,))
        else:
            self.db.execute("INSERT INTO meta (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value", (key, value))
        self.db.commit()

    def known(self, ids: list[int]) -> set[int]:
        if not ids:
            return set()
        marks = ",".join("?" * len(ids))
        return {row[0] for row in self.db.execute(f"SELECT id FROM projects WHERE id IN ({marks})", ids)}

    def add(self, project: dict, baseline: bool = False) -> None:
        self.db.execute(
            "INSERT OR IGNORE INTO projects (id, first_seen, payload, posted_ok, baseline) VALUES (?, ?, ?, ?, ?)",
            (project["id"], now_iso(), json.dumps(project, ensure_ascii=False), 1 if baseline else 0, 1 if baseline else 0),
        )
        self.db.commit()

    def pending(self, limit: int = BATCH_SIZE) -> list[dict]:
        rows = self.db.execute("SELECT payload FROM projects WHERE posted_ok = 0 ORDER BY id LIMIT ?", (limit,)).fetchall()
        return [json.loads(row[0]) for row in rows]

    def pending_count(self) -> int:
        return int(self.db.execute("SELECT COUNT(*) FROM projects WHERE posted_ok = 0").fetchone()[0])

    def mark_posted(self, ids: list[int]) -> None:
        self.db.executemany("UPDATE projects SET posted_ok = 1, posted_at = ? WHERE id = ?", [(now_iso(), pid) for pid in ids])
        self.db.commit()

    def mark_attempt(self, ids: list[int]) -> None:
        self.db.executemany("UPDATE projects SET attempts = attempts + 1 WHERE id = ?", [(pid,) for pid in ids])
        self.db.commit()

    def not_emailed(self, limit: int = BATCH_SIZE) -> list[dict]:
        rows = self.db.execute("SELECT payload FROM projects WHERE posted_ok = 0 AND emailed = 0 ORDER BY id LIMIT ?", (limit,)).fetchall()
        return [json.loads(row[0]) for row in rows]

    def mark_emailed(self, ids: list[int]) -> None:
        self.db.executemany("UPDATE projects SET emailed = 1 WHERE id = ?", [(pid,) for pid in ids])
        self.db.commit()


def now_iso() -> str:
    return datetime.now(timezone.utc).replace(microsecond=0).isoformat()


# --------------------------------------------------------------------------------------------------- fetching (Playwright)

class FetchError(Exception):
    def __init__(self, message: str, status: int | None = None) -> None:
        super().__init__(message)
        self.status = status

    @property
    def is_blocked(self) -> bool:
        return self.status in (403, 429, 503)


class BrowserFetcher:
    """One headless Chromium and one persistent context, reused across cycles; relaunched after a crash."""

    BLOCKED_TYPES = {"image", "media", "font", "stylesheet"}
    # token.awswaf.com serves Mostaql's AWS WAF JavaScript challenge; without it a fresh browser never gets the page.
    ALLOWED_HOSTS = ("mostaql.com", "hsoubcdn.com", "hsoub.com", "token.awswaf.com")

    def __init__(self, config: Config) -> None:
        self.config = config
        self._playwright = None
        self._browser = None
        self._context = None

    def _start(self) -> None:
        from playwright.sync_api import sync_playwright  # imported lazily so the parser tests need no browser

        if self._playwright is None:
            self._playwright = sync_playwright().start()
        self._browser = self._playwright.chromium.launch(headless=self.config.headless, args=["--disable-dev-shm-usage"])
        self._context = self._browser.new_context(
            user_agent=self.config.user_agent,
            locale="ar",
            timezone_id="Africa/Cairo",
            viewport={"width": 1366, "height": 900},
            extra_http_headers={"Accept-Language": "ar,en;q=0.8"},
        )
        self._context.set_default_navigation_timeout(self.config.nav_timeout)
        self._context.route("**/*", self._route)
        log.info("browser started (%s)", self._browser.version)

    def _route(self, route: Any) -> None:
        req = route.request
        host = req.url.split("/")[2] if "://" in req.url else ""
        if req.resource_type in self.BLOCKED_TYPES or not any(host == allowed or host.endswith("." + allowed) for allowed in self.ALLOWED_HOSTS):
            route.abort()
        else:
            route.continue_()

    def fetch(self, url: str, wait_selector: str | None) -> str:
        for attempt in (1, 2):
            if self._context is None:
                self._start()
            page = None
            try:
                page = self._context.new_page()
                response = page.goto(url, wait_until="domcontentloaded")
                status = response.status if response else None
                if status is not None and status >= 400:
                    raise FetchError(f"HTTP {status} for {url}", status)
                if wait_selector:
                    try:
                        page.wait_for_selector(wait_selector, timeout=15000)
                    except Exception:  # noqa: BLE001 - fall through and let the parser decide
                        pass
                html = page.content()
                if parser.looks_blocked(html):
                    raise FetchError(f"bot challenge served for {url}", 403)
                return html
            except FetchError:
                raise
            except Exception as exc:  # noqa: BLE001 - Playwright raises many types
                message = str(exc).splitlines()[0][:300]
                if attempt == 1 and ("closed" in message.lower() or "crash" in message.lower() or "disconnected" in message.lower()):
                    log.warning("browser problem (%s), relaunching", message)
                    self.close(keep_driver=True)
                    continue
                raise FetchError(f"navigation failed for {url}: {message}") from exc
            finally:
                if page is not None:
                    try:
                        page.close()
                    except Exception:  # noqa: BLE001
                        pass
        raise FetchError(f"navigation failed for {url}")

    def close(self, keep_driver: bool = False) -> None:
        for closer in (self._context, self._browser):
            try:
                if closer is not None:
                    closer.close()
            except Exception:  # noqa: BLE001
                pass
        self._context = None
        self._browser = None
        if not keep_driver and self._playwright is not None:
            try:
                self._playwright.stop()
            except Exception:  # noqa: BLE001
                pass
            self._playwright = None


# --------------------------------------------------------------------------------------------------- delivery

def sign(secret: str, timestamp: int, body: bytes) -> str:
    return "sha256=" + hmac.new(secret.encode(), str(timestamp).encode() + b"." + body, hashlib.sha256).hexdigest()


def post_json(url: str, payload: dict, config: Config, secret: str | None, event: str | None = None) -> tuple[int, dict]:
    body = json.dumps(payload, ensure_ascii=False, separators=(",", ":")).encode("utf-8")
    timestamp = int(time.time())
    headers = {
        "Content-Type": "application/json",
        "Accept": "application/json",
        "User-Agent": f"CodeFanz-MostaqlWatcher/{VERSION}",
        "X-CodeFanz-Timestamp": str(timestamp),
        "X-CodeFanz-Delivery": str(uuid.uuid4()),
    }
    if secret:
        headers["X-CodeFanz-Signature"] = sign(secret, timestamp, body)
    if event:
        headers["X-CodeFanz-Event"] = event
    req = urlrequest.Request(url, data=body, headers=headers, method="POST")
    context = None if config.verify_tls else ssl._create_unverified_context()  # noqa: S323 - opt-in for local self-signed
    try:
        with urlrequest.urlopen(req, timeout=config.http_timeout, context=context) as response:
            raw = response.read().decode("utf-8", "replace")
            return response.status, safe_json(raw)
    except urlerror.HTTPError as exc:
        return exc.code, safe_json(exc.read().decode("utf-8", "replace"))


def safe_json(raw: str) -> dict:
    try:
        value = json.loads(raw)
        return value if isinstance(value, dict) else {"body": raw[:300]}
    except ValueError:
        return {"body": raw[:300]}


def send_direct_email(config: Config, projects: list[dict], reason: str) -> None:
    message = EmailMessage()
    count = len(projects)
    message["Subject"] = f"مستقل: {projects[0]['title'][:80]}" if count == 1 else f"مستقل: {count} مشاريع جديدة"
    message["From"] = formataddr(("Mostaql watcher", config.smtp_from))
    message["To"] = ", ".join(config.smtp_to)
    message["Message-ID"] = make_msgid(domain="mostaql-watcher.local")
    text_parts = [f"{count} new Mostaql project(s). Sent directly by the watcher ({reason}).", ""]
    html_parts = [f'<div dir="rtl" style="font-family:Tahoma,Arial,sans-serif;text-align:right"><p style="color:#6b7280">{count} مشروع جديد على مستقل — أُرسل مباشرة من المراقب ({escape(reason)})</p>']
    for project in projects:
        budget = budget_label(project)
        text_parts += [project["title"], project["url"], f"Budget: {budget}", (project.get("description") or project.get("brief") or "")[:600], ""]
        html_parts.append(
            f'<div style="border:1px solid #e5e7eb;border-radius:8px;padding:12px;margin:12px 0">'
            f'<h3 style="margin:0 0 6px"><a href="{escape(project["url"])}">{escape(project["title"])}</a></h3>'
            f'<p style="margin:0 0 6px;color:#4b5563">الميزانية: <span dir="ltr">{escape(budget)}</span>'
            + (f' · العروض: {project["bids_count"]}' if project.get("bids_count") is not None else "")
            + f'</p><p style="white-space:pre-line;margin:0">{escape((project.get("description") or project.get("brief") or "")[:600])}</p></div>'
        )
    html_parts.append("</div>")
    message.set_content("\n".join(text_parts))
    message.add_alternative("".join(html_parts), subtype="html")

    if config.smtp_ssl:
        server: smtplib.SMTP = smtplib.SMTP_SSL(config.smtp_host, config.smtp_port, timeout=30, context=ssl.create_default_context())
    else:
        server = smtplib.SMTP(config.smtp_host, config.smtp_port, timeout=30)
    with server:
        if config.smtp_starttls and not config.smtp_ssl:
            server.starttls(context=ssl.create_default_context())
        if config.smtp_user:
            server.login(config.smtp_user, config.smtp_pass)
        server.send_message(message)


def budget_label(project: dict) -> str:
    low, high = project.get("budget_min"), project.get("budget_max")
    if low is None and high is None:
        return "—"
    low = low if low is not None else high
    high = high if high is not None else low
    return f"${low:,.0f}" if low == high else f"${low:,.0f} – ${high:,.0f}"


# --------------------------------------------------------------------------------------------------- the watcher

class Watcher:
    def __init__(self, config: Config, args: argparse.Namespace) -> None:
        self.config = config
        self.args = args
        self.state = State(config.state_dir / "state.sqlite3")
        self.fetcher = BrowserFetcher(config)
        self.failures = 0
        self.last_error: str | None = None

    # One check: listing → new ids → details → deliver → heartbeat.
    def cycle(self) -> dict:
        started = time.monotonic()
        stats: dict[str, Any] = {"found": 0, "new": 0, "delivered": 0, "pending": 0, "detail_fetches": 0}
        error: str | None = None

        try:
            listing = self.fetch_listing(self.config.list_url)
            stats["found"] = len(listing)

            if self.state.get("initialized") is None:
                self.first_run(listing)
            else:
                fresh, stats["detail_fetches"] = self.collect_new(listing)
                stats["new"] = len(fresh)
                self.notify_n8n(fresh)
            self.failures = 0
        except FetchError as exc:
            error = str(exc)
            self.failures += 1
            stats["http_status"] = exc.status
            log.error("fetch failed (%d in a row): %s", self.failures, error)

        delivered, delivery_error = self.deliver()
        stats["delivered"] = delivered
        stats["pending"] = self.state.pending_count()
        error = error or delivery_error
        stats["duration_ms"] = int((time.monotonic() - started) * 1000)
        stats["finished_at"] = now_iso()
        self.last_error = error
        self.heartbeat(stats, error)
        log.info("cycle done: %s listed, %s new, %s delivered, %s waiting (%d ms)", stats["found"], stats["new"], stats["delivered"], stats["pending"], stats["duration_ms"])
        return stats

    def fetch_listing(self, url: str) -> list[dict]:
        html = self.fetcher.fetch(url, "tr.project-row")
        projects = parser.parse_listing(html)
        if not projects:
            raise FetchError("no projects found on the listing page (markup changed or the page was blocked)")
        return projects

    def first_run(self, listing: list[dict]) -> None:
        pages = [listing]
        for page in range(2, self.args.backfill_pages + 1):
            if stop_event.wait(self.config.detail_delay + random.uniform(0, 2)):
                break
            sep = "&" if "?" in self.config.list_url else "?"
            try:
                pages.append(self.fetch_listing(f"{self.config.list_url}{sep}page={page}"))
            except FetchError as exc:
                log.warning("backfill page %d failed: %s", page, exc)
                break

        projects = [project for page in pages for project in page]
        if self.args.notify_existing:
            for project in projects:
                self.state.add(project)
            log.info("first run: %d existing projects queued for delivery (--notify-existing)", len(projects))
        else:
            for project in projects:
                self.state.add(project, baseline=True)
            log.info("first run: %d existing projects marked as seen without notifying (use --notify-existing to deliver them)", len(projects))
        self.state.set("initialized", now_iso())

    def collect_new(self, listing: list[dict]) -> tuple[list[dict], int]:
        known = self.state.known([project["id"] for project in listing])
        fresh = [project for project in listing if project["id"] not in known]
        collected: list[dict] = []
        details = 0
        for index, project in enumerate(reversed(fresh)):  # oldest first
            if self.config.detail_fetch and details < self.config.max_details and not stop_event.is_set():
                if details > 0 and stop_event.wait(self.config.detail_delay + random.uniform(0, 1.5)):
                    break
                try:
                    detail = parser.parse_detail(self.fetcher.fetch(project["url"], "#project-brief"))
                    details += 1
                    project = {**project, **{key: value for key, value in detail.items() if value not in (None, "", [])}}
                except FetchError as exc:
                    details += 1
                    log.warning("detail page for %s failed, delivering the listing data only: %s", project["id"], exc)
            self.state.add(project)
            collected.append(project)
            log.info("new project %s: %s", project["id"], project["title"])
        return collected, details

    def deliver(self) -> tuple[int, str | None]:
        pending = self.state.pending()
        if not pending:
            self.state.set("ingest_failing_since", None)
            return 0, None

        delivered = 0
        error = None
        if self.config.ingest_url and self.config.secret:
            ids = [project["id"] for project in pending]
            self.state.mark_attempt(ids)
            try:
                status, body = post_json(self.config.ingest_url, {"projects": [self.ingest_item(p) for p in pending], "watcher": {"version": VERSION}}, self.config, self.config.secret)
            except (urlerror.URLError, OSError, TimeoutError) as exc:
                status, body = 0, {"error": str(exc)[:200]}
            if 200 <= status < 300:
                self.state.mark_posted(ids)
                self.state.set("ingest_failing_since", None)
                delivered = len(ids)
                log.info("delivered %d project(s) to Laravel: %d new there", delivered, len(body.get("created", [])))
            else:
                error = f"ingest failed: HTTP {status} {body.get('error') or body.get('message') or body.get('body', '')}".strip()[:300]
                log.error(error)
                if self.state.get("ingest_failing_since") is None:
                    self.state.set("ingest_failing_since", str(int(time.time())))
        else:
            error = "LARAVEL_INGEST_URL / LARAVEL_SECRET not set: projects are kept until they are configured"
            log.warning(error)
            if self.state.get("ingest_failing_since") is None:
                self.state.set("ingest_failing_since", str(int(time.time())))

        self.maybe_direct_email()
        return delivered, error

    def ingest_item(self, project: dict) -> dict:
        allowed = ("id", "url", "title", "brief", "description", "client_name", "category", "published_at", "bids_count", "budget_min", "budget_max", "currency", "duration", "skills")
        item = {key: project[key] for key in allowed if project.get(key) not in (None, "", [])}
        # Percent-encoded Arabic slugs can pass Laravel's 500-char limit and fail the whole batch; Mostaql redirects /project/{id}.
        item["url"] = f"{parser.BASE_URL}/project/{project['id']}"
        item["raw"] = {key: project[key] for key in ("project_status", "project_type", "client_hire_rate") if project.get(key)}
        return item

    def notify_n8n(self, fresh: list[dict]) -> None:
        """Optional, best effort: new projects straight to an n8n webhook (Laravel also fires project_watch.new_project)."""
        if not self.config.n8n_url or not fresh:
            return
        try:
            status, _ = post_json(self.config.n8n_url, {"event": "mostaql.new_projects", "projects": [self.ingest_item(p) for p in fresh]}, self.config, self.config.n8n_secret or None, "mostaql.new_projects")
            log.info("n8n webhook answered HTTP %s", status)
        except (urlerror.URLError, OSError, TimeoutError) as exc:
            log.warning("n8n webhook failed: %s", exc)

    def maybe_direct_email(self) -> None:
        failing_since = self.state.get("ingest_failing_since")
        overdue = failing_since is not None and time.time() - int(failing_since) >= self.config.direct_email_after * 60
        if not (self.config.direct_email or overdue):
            return
        if not self.config.smtp_configured:
            if overdue:
                log.warning("Laravel unreachable for %d+ minutes and SMTP is not configured: no direct email", self.config.direct_email_after)
            return
        projects = self.state.not_emailed()
        if not projects:
            return
        reason = "NOTIFY_DIRECT_EMAIL" if self.config.direct_email else f"Laravel unreachable for {self.config.direct_email_after}+ min"
        try:
            send_direct_email(self.config, projects, reason)
            self.state.mark_emailed([project["id"] for project in projects])
            log.info("emailed %d project(s) directly to %s", len(projects), ", ".join(self.config.smtp_to))
        except (smtplib.SMTPException, OSError) as exc:
            log.error("direct email failed: %s", exc)

    def heartbeat(self, stats: dict, error: str | None) -> None:
        if not (self.config.heartbeat_url and self.config.secret):
            return
        payload = {
            "status": "error" if error else "ok",
            "last_error": error,
            "version": VERSION,
            "mode": "once" if self.args.once else "daemon",
            "interval": self.config.interval,
            "cycle": stats,
        }
        try:
            status, body = post_json(self.config.heartbeat_url, payload, self.config, self.config.secret)
            if not 200 <= status < 300:
                log.warning("heartbeat answered HTTP %s %s", status, body.get("error", ""))
        except (urlerror.URLError, OSError, TimeoutError) as exc:
            log.warning("heartbeat failed: %s", exc)

    def next_delay(self) -> float:
        base = self.config.interval
        if self.failures:
            # Exponential backoff; a block (403/429) starts at five minutes.
            start = 300 if self.last_error and ("HTTP 403" in self.last_error or "HTTP 429" in self.last_error or "challenge" in self.last_error) else base
            base = min(MAX_BACKOFF, start * (2 ** (self.failures - 1)))
        return base * random.uniform(0.85, 1.15)

    def close(self) -> None:
        self.fetcher.close()
        self.state.db.close()


# --------------------------------------------------------------------------------------------------- entry point

def acquire_lock(path: Path):
    path.parent.mkdir(parents=True, exist_ok=True)
    handle = open(path, "w")  # noqa: SIM115 - kept open for the lifetime of the process
    try:
        fcntl.flock(handle, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except BlockingIOError:
        handle.close()
        return None
    handle.write(str(os.getpid()))
    handle.flush()
    return handle


def main(argv: list[str] | None = None) -> int:
    arguments = argparse.ArgumentParser(description="Watch Mostaql for new development projects.")
    arguments.add_argument("--once", action="store_true", help="run a single check and exit")
    arguments.add_argument("--interval", type=int, help=f"seconds between checks in daemon mode (min {MIN_INTERVAL}); overrides POLL_INTERVAL")
    arguments.add_argument("--notify-existing", action="store_true", help="first run only: deliver the projects already listed instead of only marking them seen")
    arguments.add_argument("--backfill-pages", type=int, default=1, help="first run only: also read listing pages 2..N")
    arguments.add_argument("--env-file", default=str(HERE / ".env"), help="configuration file (default: .env next to this script)")
    args = arguments.parse_args(argv)

    config = Config(load_env_file(Path(args.env_file)))
    if args.interval:
        config.interval = max(MIN_INTERVAL, args.interval)

    logging.basicConfig(level=getattr(logging, config.log_level, logging.INFO), format="%(asctime)s %(levelname)s %(message)s", stream=sys.stdout)
    logging.getLogger("asyncio").setLevel(logging.WARNING)

    lock = acquire_lock(config.state_dir / "watcher.lock")
    if lock is None:
        log.info("another watcher instance is running; exiting")
        return 0

    def request_stop(signum: int, _frame: Any) -> None:
        log.info("signal %d received, stopping after the current step", signum)
        stop_event.set()

    signal.signal(signal.SIGTERM, request_stop)
    signal.signal(signal.SIGINT, request_stop)

    if not config.ingest_url or not config.secret:
        log.warning("LARAVEL_INGEST_URL or LARAVEL_SECRET is missing: projects will be kept in the state file until configured")

    watcher = Watcher(config, args)
    log.info("Mostaql watcher %s started (%s, every %ds)", VERSION, "once" if args.once else "daemon", config.interval)
    try:
        while not stop_event.is_set():
            stats = watcher.cycle()
            if args.once:
                return 1 if watcher.last_error and not stats.get("found") else 0
            delay = watcher.next_delay()
            log.debug("sleeping %.0fs", delay)
            stop_event.wait(delay)
    finally:
        watcher.close()
        log.info("stopped")
    return 0


if __name__ == "__main__":
    # Started with the system python3 (e.g. ./mostaql_watcher.py): switch to the .venv that has Playwright.
    venv = HERE / ".venv"
    if (venv / "bin" / "python").exists() and Path(sys.prefix).resolve() != venv.resolve():
        os.execv(str(venv / "bin" / "python"), [str(venv / "bin" / "python"), str(Path(__file__).resolve()), *sys.argv[1:]])
    sys.exit(main())
