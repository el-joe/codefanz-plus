Most bilingual sites start with an English stylesheet and an `rtl.css` file that undoes half of it: every `margin-left` gets a matching `[dir="rtl"]` rule that zeroes it and sets `margin-right` instead. It works until someone adds a component and forgets the override. CSS logical properties remove that second file. You describe spacing and position in terms of where text starts and ends, and the browser maps it to left or right based on the document direction.

This article covers the properties you will actually use, the few places where direction is not handled for you, the Tailwind CSS v4 utilities that wrap them, and a practical way to migrate an existing stylesheet.

## Physical versus logical

Physical properties name a side of the screen: left, right, top, bottom. Logical properties name a side of the text flow: inline start and end (along the line), block start and end (across lines, usually top and bottom).

In an English page, inline start is the left. In an Arabic page with `dir="rtl"`, inline start is the right. Same rule, both directions.

| Physical | Logical |
| --- | --- |
| `margin-left` / `margin-right` | `margin-inline-start` / `margin-inline-end` |
| `padding-left` + `padding-right` | `padding-inline` |
| `left` / `right` | `inset-inline-start` / `inset-inline-end` |
| `border-left` | `border-inline-start` |
| `border-top-left-radius` | `border-start-start-radius` |
| `text-align: left` | `text-align: start` |
| `top` / `bottom` | `inset-block-start` / `inset-block-end` |

The shorthands are handy: `padding-inline: 1rem 2rem` sets start then end, and `margin-block: 0` clears top and bottom. [MDN's guide to logical properties](https://developer.mozilla.org/en-US/docs/Web/CSS/CSS_logical_properties_and_values) lists the full set.

## Before and after

Here is a typical card written with physical properties and an RTL override file:

```css
/* main.css */
.card {
  margin-left: 1rem;
  padding-right: 2rem;
  border-left: 4px solid var(--accent);
  text-align: left;
}
.card .badge { position: absolute; top: 0; right: 0; }

/* rtl.css */
[dir="rtl"] .card {
  margin-left: 0;
  margin-right: 1rem;
  padding-right: 0;
  padding-left: 2rem;
  border-left: 0;
  border-right: 4px solid var(--accent);
  text-align: right;
}
[dir="rtl"] .card .badge { right: auto; left: 0; }
```

And the same component with logical properties, no override needed:

```css
.card {
  margin-inline-start: 1rem;
  padding-inline-end: 2rem;
  border-inline-start: 4px solid var(--accent);
  text-align: start;
}
.card .badge {
  position: absolute;
  inset-block-start: 0;
  inset-inline-end: 0;
}
```

Half the code, one source of truth, and a new component written this way is RTL-ready on day one.

## What already respects direction

You do not need to convert everything. Several layout systems are direction-aware by design:

- **Flexbox.** `flex-direction: row` lays items out from the inline start, so a row flips automatically in RTL. `justify-content: flex-start` and `gap` follow suit.
- **Grid.** Column 1 is on the start side. Named areas and `grid-column` lines follow direction too.
- **Text.** `text-align: start` and the default alignment follow `dir`.

The common mistake is fighting these with `flex-direction: row-reverse` inside an RTL override. If the page declares `dir="rtl"`, a normal row is already right to left, and reversing it puts it back.

## What does not flip

Some properties are purely geometric and ignore direction. These still need an explicit override.

### Transforms and animations

A positive `translateX()` always moves right. A drawer that slides in from the start side needs a different value in RTL. The `:dir()` pseudo-class, now supported in current major browsers, keeps the override next to the rule:

```css
.drawer { transform: translateX(-100%); }
.drawer:dir(rtl) { transform: translateX(100%); }

.hero { background-position: right center; }
.hero:dir(rtl) { background-position: left center; }

.icon-directional:dir(rtl) { transform: scaleX(-1); }
```

If you support older browsers, `[dir="rtl"] .drawer` does the same job.

### Background position and gradients

`background-position` and `linear-gradient(to right, ...)` are physical. Override them, or pick decorative images that work in both directions.

### Icons

Only mirror icons that express direction: arrows, chevrons, reply, send, undo. Never apply `scaleX(-1)` to all icons, because logos, checkmarks, play buttons and clocks must stay as they are. Our [RTL design checklist](/en/blog/rtl-design-checklist) has the full list of what should and should not mirror.

<aside data-callout="info">

**Note:** `float: inline-start` and `inline-end` exist and are supported in current browsers, but check MDN's compatibility table if you support older ones. Most layouts no longer need floats anyway.

</aside>

## Tailwind CSS v4 logical utilities

Tailwind ships logical versions of the spacing and position utilities, so the same approach works in utility classes:

| Physical | Logical |
| --- | --- |
| `ml-4` / `mr-4` | `ms-4` / `me-4` |
| `pl-4` / `pr-4` | `ps-4` / `pe-4` |
| `left-0` / `right-0` | `start-0` / `end-0` |
| `text-left` | `text-start` |
| `border-l-4` | `border-s-4` |
| `rounded-l-lg` | `rounded-s-lg` |

Recent v4 releases also add `inset-s-*` and `inset-e-*` alongside `start-*` and `end-*`; check the documentation for the version you run. In v4, `space-x-*` is already built on logical margins, though `gap` is usually the cleaner choice.

For the cases that need a real override, the `rtl:` and `ltr:` variants apply a class only in one direction:

```html
<div dir="rtl" class="relative flex items-center gap-3 ps-4 pe-6 border-s-4 border-amber-500 rounded-e-lg">
  <svg class="size-5 rtl:-scale-x-100" aria-hidden="true"><!-- arrow --></svg>
  <p class="text-start">تم شحن طلبك وسيصل خلال يومين.</p>
  <span class="absolute top-0 end-0">جديد</span>
  <a class="ms-auto" href="/orders">تتبّع</a>
</div>
```

The arrow flips only in RTL, the badge sits at the end corner in both directions, and the link is pushed to the end of the row.

## Migrating an existing stylesheet

You do not need a rewrite. A staged migration works well:

1. **Fix the root.** Make sure every page sets `lang` and `dir` on `<html>`. Logical properties and the `rtl:` variant depend on it.
2. **Find physical properties.** A quick search shows the size of the job:

```bash
grep -rnE "(margin|padding|border)-(left|right)|text-align: *(left|right)|(^|[^-])(left|right): " resources/css
grep -rnoE "\b(ml|mr|pl|pr|left|right|border-l|border-r|rounded-l|rounded-r)-[0-9a-z]+|\btext-(left|right)\b" resources/views | wc -l
```

3. **Convert shared components first.** Buttons, cards, forms and navigation give the most coverage per change.
4. **Delete overrides as you go.** Each converted rule should remove its `[dir="rtl"]` twin. If the override file is not shrinking, the migration is not finished.
5. **Keep intentional physical values.** A tooltip arrow, a chart axis or a decorative image may need to stay physical. Leave a short comment so nobody converts it later.
6. **Review both directions.** Compare key screens in LTR and RTL after each batch; visual regression tests catch the layout shifts that a code review misses.

## Where to start

Write every new component with logical properties from today, then migrate shared components in small batches. If you are building Arabic apps too, the same thinking applies in Flutter; see [building RTL apps in Flutter](/en/blog/building-rtl-apps-in-flutter). Our [web development team](/en/services/web-development) builds bilingual front ends this way, and you can [request a free estimate](/en/quote) for yours.
