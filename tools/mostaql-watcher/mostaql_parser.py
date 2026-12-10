"""Parsing of Mostaql pages (standard library only, no browser).

parse_listing(html) -> list of projects on https://mostaql.com/projects?category=development&sort=latest
parse_detail(html)  -> budget, duration, skills, description, client, category of https://mostaql.com/project/<id>

Markup (verified 2026-12-02):
  listing: <tr class="project-row"> … <h2><a href="https://mostaql.com/project/<id>-<slug>">title</a></h2>
           <ul class="project__meta"><li><bdi>client</bdi></li><li><time datetime="2026-12-02 14:15:03"></li>
           <li>12 عرض</li></ul> <p class="project__brief"><a class="details-url">brief</a></p>
  detail:  #project-meta-panel .meta-row (.meta-label / .meta-value): حالة المشروع, تاريخ النشر, نوع المشروع,
           الميزانية (span[data-type=project-budget_range] "$250.00 - $500.00"), مدة التنفيذ; ul.skills bdi;
           #projectDetailsTab .carda__content (description); employer_widget .profile__name bdi (client);
           ol.breadcrumb li[data-index=2] (category).
Every field degrades to None when the markup changes; only the project id, URL and title are required.
"""

from __future__ import annotations

import re
from html.parser import HTMLParser
from typing import Callable, Iterator
from urllib.parse import urljoin

BASE_URL = "https://mostaql.com"
PROJECT_URL_RE = re.compile(r"^https?://(?:www\.)?mostaql\.com/project/(\d+)(?:-[^/?#]*)?")
VOID = {"area", "base", "br", "col", "embed", "hr", "img", "input", "link", "meta", "source", "track", "wbr"}
BLOCK = {"p", "div", "br", "li", "tr", "h1", "h2", "h3", "h4", "h5", "h6", "ul", "ol", "table"}
ARABIC_DIGITS = str.maketrans("٠١٢٣٤٥٦٧٨٩٬٫", "0123456789,.")


class Node:
    __slots__ = ("tag", "attrs", "children", "parent")

    def __init__(self, tag: str, attrs: dict[str, str], parent: "Node | None" = None) -> None:
        self.tag = tag
        self.attrs = attrs
        self.children: list["Node | str"] = []
        self.parent = parent

    @property
    def classes(self) -> set[str]:
        return set(self.attrs.get("class", "").split())

    def iter(self) -> Iterator["Node"]:
        for child in self.children:
            if isinstance(child, Node):
                yield child
                yield from child.iter()

    def find_all(self, predicate: Callable[["Node"], bool]) -> list["Node"]:
        return [node for node in self.iter() if predicate(node)]

    def find(self, predicate: Callable[["Node"], bool]) -> "Node | None":
        return next((node for node in self.iter() if predicate(node)), None)

    def text(self, blocks: bool = False) -> str:
        parts: list[str] = []
        self._collect(parts, blocks)
        raw = "".join(parts)
        if blocks:
            lines = [re.sub(r"[ \t ]+", " ", line).strip() for line in raw.split("\n")]
            return re.sub(r"\n{3,}", "\n\n", "\n".join(lines)).strip()
        return re.sub(r"\s+", " ", raw).strip()

    def _collect(self, parts: list[str], blocks: bool) -> None:
        for child in self.children:
            if isinstance(child, str):
                parts.append(child)
            elif child.tag not in ("script", "style"):
                if blocks and child.tag in BLOCK:
                    parts.append("\n")
                child._collect(parts, blocks)
                if blocks and child.tag in BLOCK:
                    parts.append("\n")


class _TreeBuilder(HTMLParser):
    def __init__(self) -> None:
        super().__init__(convert_charrefs=True)
        self.root = Node("#root", {})
        self.stack = [self.root]

    def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        node = Node(tag, {key: (value or "") for key, value in attrs}, self.stack[-1])
        self.stack[-1].children.append(node)
        if tag not in VOID:
            self.stack.append(node)

    def handle_startendtag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        self.stack[-1].children.append(Node(tag, {key: (value or "") for key, value in attrs}, self.stack[-1]))

    def handle_endtag(self, tag: str) -> None:
        # Close up to the matching open tag; stray end tags are ignored.
        for index in range(len(self.stack) - 1, 0, -1):
            if self.stack[index].tag == tag:
                del self.stack[index:]
                return

    def handle_data(self, data: str) -> None:
        self.stack[-1].children.append(data)


def parse_html(html: str) -> Node:
    builder = _TreeBuilder()
    builder.feed(html)
    builder.close()
    return builder.root


def has_class(name: str, tag: str | None = None) -> Callable[[Node], bool]:
    return lambda node: (tag is None or node.tag == tag) and name in node.classes


def project_id(url: str) -> int | None:
    match = PROJECT_URL_RE.match(url.strip())
    return int(match.group(1)) if match else None


def to_int(text: str | None) -> int | None:
    if not text:
        return None
    match = re.search(r"\d+", text.translate(ARABIC_DIGITS).replace(",", ""))
    return int(match.group(0)) if match else None


def parse_amounts(text: str | None) -> list[float]:
    if not text:
        return []
    normalised = text.translate(ARABIC_DIGITS)
    return [float(value.replace(",", "")) for value in re.findall(r"\d[\d,]*(?:\.\d+)?", normalised)]


def parse_listing(html: str) -> list[dict]:
    root = parse_html(html)
    projects: list[dict] = []
    seen: set[int] = set()

    for row in root.find_all(has_class("project-row", "tr")):
        heading = row.find(lambda node: node.tag in ("h2", "h3") and node.find(lambda a: a.tag == "a" and "href" in a.attrs) is not None)
        link = heading.find(lambda node: node.tag == "a" and "href" in node.attrs) if heading else None
        if link is None:
            continue
        url = urljoin(BASE_URL, link.attrs["href"])
        pid = project_id(url)
        title = link.text()
        if pid is None or not title or pid in seen:
            continue
        seen.add(pid)

        meta = row.find(has_class("project__meta"))
        client = None
        published = None
        bids = None
        if meta is not None:
            for item in meta.find_all(lambda node: node.tag == "li"):
                bdi = item.find(lambda node: node.tag == "bdi")
                time = item.find(lambda node: node.tag == "time")
                text = item.text()
                if time is not None and published is None:
                    published = time.attrs.get("datetime") or None
                elif bdi is not None and client is None:
                    client = bdi.text() or None
                elif "عرض" in text or "عروض" in text:
                    bids = to_int(text) if to_int(text) is not None else 0

        brief_node = row.find(has_class("project__brief"))
        brief = brief_node.text() if brief_node is not None else None

        projects.append({
            "id": pid,
            "url": canonical_url(url),
            "title": title,
            "client_name": client,
            "published_at": published,
            "bids_count": bids,
            "brief": brief or None,
        })

    return projects


def canonical_url(url: str) -> str:
    """Absolute https URL with the slug percent-encoding kept as Mostaql prints it."""
    url = urljoin(BASE_URL, url.strip())
    return url.replace("http://", "https://", 1).split("#", 1)[0]


def parse_detail(html: str) -> dict:
    root = parse_html(html)
    result: dict = {}

    panel = root.find(lambda node: node.attrs.get("id") == "project-meta-panel") or root
    meta: dict[str, Node] = {}
    for row in panel.find_all(has_class("meta-row")):
        label = row.find(has_class("meta-label"))
        value = row.find(has_class("meta-value"))
        if label is not None and value is not None:
            meta.setdefault(label.text(), value)

    budget_node = panel.find(lambda node: node.attrs.get("data-type") == "project-budget_range") or meta.get("الميزانية")
    if budget_node is not None:
        budget_text = budget_node.text()
        amounts = parse_amounts(budget_text)
        if amounts:
            result["budget_min"] = min(amounts)
            result["budget_max"] = max(amounts)
            # Mostaql budgets are always in US dollars.
            result["currency"] = "USD"

    for label, key in (("مدة التنفيذ", "duration"), ("حالة المشروع", "project_status"), ("نوع المشروع", "project_type")):
        if label in meta and meta[label].text():
            result[key] = meta[label].text()

    if "تاريخ النشر" in meta:
        time = meta["تاريخ النشر"].find(lambda node: node.tag == "time")
        if time is not None and time.attrs.get("datetime"):
            result["published_at"] = time.attrs["datetime"]

    skills_list = panel.find(has_class("skills", "ul")) or root.find(has_class("skills", "ul"))
    if skills_list is not None:
        skills = []
        for item in skills_list.find_all(lambda node: node.tag == "li"):
            text = (item.find(lambda node: node.tag == "bdi") or item).text()
            if text and text not in skills:
                skills.append(text)
        if skills:
            result["skills"] = skills

    details = root.find(lambda node: node.attrs.get("id") == "projectDetailsTab")
    content = details.find(has_class("carda__content")) if details is not None else root.find(has_class("carda__content"))
    if content is not None and content.text(blocks=True):
        result["description"] = content.text(blocks=True)

    employer = root.find(lambda node: node.attrs.get("data-type") == "employer_widget")
    if employer is not None:
        name = employer.find(has_class("profile__name"))
        if name is not None and name.text():
            result["client_name"] = name.text()
        rate = employer.find(lambda node: node.tag == "label" and any(c.startswith("label-rating") for c in node.classes))
        if rate is not None and rate.text():
            result["client_hire_rate"] = rate.text()

    crumb = root.find(lambda node: node.tag == "li" and node.attrs.get("data-index") == "2")
    if crumb is not None and crumb.text():
        result["category"] = crumb.text()

    return result


def looks_blocked(html: str) -> bool:
    """Cloudflare / AWS WAF bot challenge pages instead of Mostaql content."""
    head = html[:5000].lower()
    return any(marker in head for marker in ("just a moment", "cf-challenge", "attention required", "window.gokuprops"))

