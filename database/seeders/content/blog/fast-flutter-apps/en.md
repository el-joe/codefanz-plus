"The app feels slow" is one of the most common complaints we hear about Flutter apps we are asked to rescue, and one of the least precise. Sometimes it is a list that stutters while scrolling. Sometimes it is a three-second white screen on launch, or a product page that waits for four API calls before showing anything. Each has a different cause, and guessing usually means optimising the wrong thing.

This article is the order we work in when making Flutter apps feel fast: measure first, then fix rebuilds, lists, images, parsing, startup and the network. Examples use Flutter 3 and Dart 3.

## Measure in profile mode first

Never judge performance in debug mode. Debug builds run with a JIT compiler and extra checks, and they are much slower than what users get. Run the app with `flutter run --profile` on a real device, ideally a mid-range Android phone similar to what your customers own, not the newest iPhone on your desk.

Then open DevTools and use the Performance view:

- **The frame chart** shows each frame. At 60 Hz a frame has about 16 ms; frames that miss the budget are highlighted.
- **UI thread or raster thread.** A slow UI thread means your Dart code (build, layout) is doing too much. A slow raster thread means the frame is expensive to draw: large images, clips, blurs, layers.
- **Track widget builds**, under the enhanced tracing options, shows which widgets rebuild in each frame. This is usually where the first surprises appear.

Write down one number before changing anything: the worst frame time while scrolling the main list, or the time to first useful screen. Improve that number, then pick the next one.

## Avoid broad rebuilds

Flutter is fast at rebuilding widgets, but not when a single `setState` at the top of a page rebuilds hundreds of them sixty times a second.

- **Use `const` constructors** wherever the inputs are fixed. A `const` widget is created once and Flutter can skip rebuilding that subtree.
- **Push state down.** If only the cart badge changes, only the badge should listen to the cart. Split large `build` methods into smaller widgets so each one rebuilds on its own.
- **Listen to the slice you need.** With Provider, `context.select` rebuilds only when a selected value changes; with Riverpod, `ref.watch(provider.select(...))` does the same. Our article on [state management in Flutter](/en/blog/flutter-state-management) covers how to choose and structure this.
- **Keep animations local.** A countdown timer or a progress animation should live in its own small widget, not in the page's state.

## Lists: build lazily and paginate

A `ListView` with a `children:` list builds every item up front. For anything longer than a screen, use `ListView.builder` (or `SliverList` with a builder delegate), which builds only the visible items. If all rows have the same height, set `itemExtent` or `prototypeItem` so Flutter does not need to lay out each row to know where it goes.

Do not load a thousand products to show ten. Paginate on the server and fetch the next page as the user approaches the end:

```dart
@override
void initState() {
  super.initState();
  _controller.addListener(() {
    if (_controller.position.extentAfter < 600 && !_loading && _hasMore) {
      _loadNextPage();
    }
  });
}
```

The `_loading` guard matters: without it, a fast scroll fires the same request several times.

## Size images for the screen

Images are the most common cause of raster-thread jank and memory pressure we see. A 4000-pixel product photo shown in a 120-pixel thumbnail is decoded at full size unless you say otherwise.

```dart
final dpr = MediaQuery.devicePixelRatioOf(context);

Image.network(
  product.imageUrl,
  width: 120,
  height: 120,
  fit: BoxFit.cover,
  cacheWidth: (120 * dpr).round(),
);
```

`cacheWidth` (or `cacheHeight`) tells the engine to decode the image at that size, which cuts memory use and decode time sharply. If you use `cached_network_image`, its `memCacheWidth` and `memCacheHeight` do the same job and also give you a disk cache.

Fix it at the source too. Have the backend generate a few sizes (thumbnail, card, full) when an image is uploaded, and request the one the screen needs. Downloading a smaller file is always faster than resizing a large one on the phone.

<aside data-callout="tip">

**Tip:** Turn on "Highlight oversized images" in the DevTools inspector. It flags images decoded larger than they are displayed, which makes the worst offenders easy to find.

</aside>

## Move heavy JSON parsing off the UI thread

Decoding a large JSON response and mapping it to model objects runs on the same thread that draws your frames. For a small response that is fine. For a large catalogue or a long message history, it can freeze the UI for noticeable frames.

Dart makes moving that work to another isolate a one-line change:

```dart
Future<List<Product>> fetchProducts() async {
  final response = await http.get(Uri.parse('$baseUrl/products?page=1'));

  return Isolate.run(() {
    final data = jsonDecode(response.body) as Map<String, dynamic>;
    return (data['data'] as List)
        .map((item) => Product.fromJson(item as Map<String, dynamic>))
        .toList();
  });
}
```

`compute()` from Flutter's foundation library does the same thing with a slightly older API. Sending data between isolates has a cost of its own, so measure: for small payloads the main thread is often faster.

## Startup time

The first impression is the launch. Measure it with `flutter run --profile --trace-startup`, which writes timings to `build/start_up_info.json`, and check the main causes:

- **Too much in `main()`.** Initialising Firebase, analytics, remote config, the database and three SDKs before `runApp` makes users stare at the splash screen. Initialise only what the first screen needs, and start the rest after the first frame.
- **Waiting on the network.** Show the first screen with cached data or a skeleton, then refresh. Our guide to [offline-first Flutter apps](/en/blog/offline-first-flutter-apps) explains the local storage side.
- **A heavy first screen.** A home page with a carousel, five horizontal lists and a video is slow to build anywhere. Load the sections below the fold after the first frame.

## Impeller and the remaining jank

Older Flutter versions on the Skia renderer often stuttered the first time an animation ran, because shaders were compiled at that moment. Impeller, now the default renderer on iOS and on recent Android versions, prepares its shaders ahead of time, so that class of first-run jank is largely gone.

What remains is usually your own work in the frame: expensive builds, deep layouts, large images, and effects that force extra rendering passes, such as `Opacity` around large subtrees, `ShaderMask`, blur filters and unnecessary clipping. For animated fades, prefer `FadeTransition` or `AnimatedOpacity`. Profile on the oldest device you support, because that is where these costs show.

## Fewer, smaller requests

Much of what users call "slow" is waiting for the network, especially on mobile data.

- **One screen, one request.** If a product page needs four calls, add an endpoint that returns what the page needs in one response.
- **Send only what the list shows.** A list item rarely needs the full product with its description and every variant. Use a lighter resource for lists.
- **Compress responses.** Make sure gzip or Brotli is enabled on the server for JSON.
- **Cache what does not change often.** Categories, settings and translations can be cached on the device and refreshed in the background.
- **Run independent requests in parallel** with `Future.wait`, rather than one after another.

<aside data-callout="info">

**Info:** Show something useful immediately: cached data, a skeleton that matches the final layout, or the part of the screen that is already loaded. Perceived speed counts as much as measured speed.

</aside>

## Where to start

1. Profile the main flow on a mid-range Android phone in profile mode.
2. Fix the worst rebuilds with `const`, smaller widgets and selective listening.
3. Switch long lists to builders with server-side pagination.
4. Add `cacheWidth` to images and serve resized versions from the backend.
5. Move large JSON parsing to `Isolate.run`.
6. Trim `main()` and measure startup again.

If your app needs a performance review, our [mobile app development](/en/services/mobile-app-development) team can profile it with you, or you can [request a free estimate](/en/quote).
