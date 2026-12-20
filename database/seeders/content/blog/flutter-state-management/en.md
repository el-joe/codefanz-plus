Flutter state management is the topic that starts the longest debates in any Flutter team. Provider, Riverpod, Bloc, plain `setState`: each has passionate supporters, and the official docs list even more. The good news is that all the mainstream options work. The real risk isn't picking the "wrong" library but mixing three of them and putting business logic inside widgets.

This article compares the common approaches by concept, fit, testability and boilerplate, with short examples and a side-by-side table of BLoC vs Provider vs Riverpod, so you can pick one deliberately and then stick with it.

## What "state" means in a Flutter app

It helps to split state into two kinds:

- **Ephemeral (local) state** belongs to one widget: the current tab, whether a password field is obscured, an animation's progress. Nobody else needs it.
- **App state** is shared and outlives individual screens: the signed-in user, the cart, a list of orders loaded from an API, feature flags.

Ephemeral state is fine in `setState`. The debate is about app state: where it lives, who can change it, and how widgets get rebuilt when it changes.

## setState and InheritedWidget

`setState` is built in and needs no package. Call it inside a `StatefulWidget`, and that widget rebuilds. For a form or a small screen, it's the right tool.

The trouble starts when two distant screens need the same data. You end up passing values and callbacks through constructors several levels deep. Flutter's own answer is `InheritedWidget`, which lets any descendant look data up from the tree with `context`. It's powerful but low-level, and most teams use it through a package rather than directly.

## Provider

Provider is a thin, friendly layer over `InheritedWidget`. You typically expose a `ChangeNotifier`, call `notifyListeners()` when it changes, and read it with `context.watch<T>()` or `context.read<T>()`.

- **Fits:** small and medium apps, teams new to Flutter, codebases that want minimal ceremony.
- **Watch out for:** large `ChangeNotifier` classes that mix many concerns, and runtime errors when a provider isn't found above the widget that reads it.

Provider is mature and easy to learn. Many teams later move to Riverpod or Bloc as the app and the team grow, but that isn't a requirement.

## Riverpod

Riverpod comes from the same author as Provider and fixes several of its pain points. Providers are declared as global, immutable definitions and don't depend on the widget tree, so a missing provider is caught much earlier. They can depend on each other, and async data has first-class support through `AsyncValue`.

Here's a counter using the `Notifier` API, without code generation:

```dart
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

class CounterNotifier extends Notifier<int> {
  @override
  int build() => 0;

  void increment() => state++;
}

final counterProvider =
    NotifierProvider<CounterNotifier, int>(CounterNotifier.new);

class CounterView extends ConsumerWidget {
  const CounterView({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final count = ref.watch(counterProvider);
    return TextButton(
      onPressed: () => ref.read(counterProvider.notifier).increment(),
      child: Text('$count'),
    );
  }
}
```

The app root must be wrapped in a `ProviderScope`. Riverpod also offers an optional code-generation style with annotations. It reduces typing but adds a build step, so decide on one style per project.

- **Fits:** apps with a lot of async data and derived state, teams that value compile-time safety.
- **Watch out for:** a learning curve around provider types and `ref.watch` versus `ref.read`. Follow the official Riverpod documentation for the exact version you install, since the API has evolved between major versions.

## Bloc and Cubit

The `flutter_bloc` package separates UI from logic with explicit, predictable state transitions. A **Cubit** exposes methods that `emit` new states. A **Bloc** goes further: the UI sends events, and the Bloc maps each event to new states. That gives you a clear, traceable log of what happened and why.

```dart
import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

class CounterCubit extends Cubit<int> {
  CounterCubit() : super(0);

  void increment() => emit(state + 1);
  void reset() => emit(0);
}

class CounterPage extends StatelessWidget {
  const CounterPage({super.key});

  @override
  Widget build(BuildContext context) {
    return BlocProvider(
      create: (_) => CounterCubit(),
      child: BlocBuilder<CounterCubit, int>(
        builder: (context, count) => TextButton(
          onPressed: () => context.read<CounterCubit>().increment(),
          child: Text('$count'),
        ),
      ),
    );
  }
}
```

- **Fits:** larger teams, apps with complex flows (checkout, onboarding, multi-step forms), projects where predictability and code review matter more than brevity.
- **Watch out for:** more files and classes per feature, especially with full Blocs and event classes. Start with Cubits and move to Blocs where events really help.

## Testability

All three can be tested well if logic sits outside widgets. Testing a Cubit is a plain Dart test, with no widgets and no emulator:

```dart
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('CounterCubit increments', () {
    final cubit = CounterCubit();
    cubit.increment();
    expect(cubit.state, 1);
  });
}
```

Riverpod is just as direct with a `ProviderContainer`: create it, call `container.read(counterProvider.notifier).increment()`, and assert on `container.read(counterProvider)`. Overrides let you swap a real repository for a fake one. Provider's `ChangeNotifier` classes are also plain objects you can instantiate in a test.

## BLoC vs Provider vs Riverpod: side by side

"Bloc vs Provider" is the comparison teams ask us about most, and Riverpod is usually the third option on the table. They are less opposed than the debate suggests: `flutter_bloc` itself uses Provider under the hood to make blocs available to the widget tree. The real difference is how much structure each one imposes on your state changes.

| | Provider | Riverpod | Bloc / Cubit |
| --- | --- | --- | --- |
| Core idea | Expose objects to the widget tree | Global, tree-independent provider definitions | UI sends events or calls methods; the bloc emits new states |
| How state changes | `notifyListeners()` on a `ChangeNotifier` | `state = ...` in a `Notifier` | `emit()` new immutable states |
| Reading in widgets | `context.watch` / `context.read` | `ref.watch` / `ref.read` | `BlocBuilder`, `BlocListener`, `context.read` |
| Missing dependency | Runtime error | Caught much earlier | Runtime error, like Provider |
| Async data | By hand | Built in with `AsyncValue` | States you design (loading, success, error) |
| Traceability | Low | Medium | High: every transition can be observed |
| Setup cost | Low | Medium | Medium |
| Boilerplate per feature | Low | Low to medium | Medium to high |
| Best for | Small to medium apps, new teams | Async-heavy apps, compile-time safety | Large teams, complex flows, strict reviews |
| Shared state at scale | Workable with discipline | Good | Good, very explicit |

When to choose Bloc over Provider: when several developers touch the same features, when flows have many steps and failure states (checkout, onboarding, bookings), or when you need to answer "how did the app get into this state?" from logs. When to choose Provider over Bloc: when the app is small, the team is new to Flutter, and speed of delivery matters more than ceremony. Riverpod sits between them for teams that want less boilerplate than Bloc but stronger guarantees than Provider.

More boilerplate isn't automatically bad. On a team of eight, explicit states and events make reviews easier. For a solo developer on an MVP, they can just slow you down.

## Keep business logic out of widgets

Whatever you choose, the same structure keeps an app maintainable:

1. **Widgets** render state and forward user actions. No HTTP calls, no parsing, no business rules.
2. **State holders** (a Cubit, a Notifier, a ChangeNotifier) coordinate: they call repositories and expose immutable state.
3. **Repositories and services** talk to the API, the local database and the device. They know nothing about Flutter widgets.

With that split, switching state libraries later means rewriting the middle layer, not the whole app. It also makes features like offline caching much easier to add, since the repository is the natural place for sync logic. We cover that in [offline-first Flutter apps](/en/blog/offline-first-flutter-apps).

<aside data-callout="tip">

**Tip:** Model state as immutable classes (or sealed classes for loading, success and error) instead of a bag of nullable fields. Dart 3's sealed classes and pattern matching make `switch` over states exhaustive, so the compiler tells you when a screen forgets the error case.

</aside>

## Consistency beats the "best" choice

A codebase with one well-applied approach is easier to work in than one that uses the theoretically best tool in some places and three others elsewhere. Write a short convention for your project: which library, where files live, how states are named, how errors are surfaced. Then apply it everywhere, including in code review.

A practical rule of thumb:

- **Solo developer or small MVP:** `setState` plus Provider, or Riverpod if you already know it.
- **Growing product with lots of async data:** Riverpod.
- **Larger team, complex flows, strong review culture:** Bloc/Cubit.

## Where to start

If you haven't fixed your stack yet, start with [Flutter or native](/en/blog/flutter-or-native), then pick one state approach and write it down before the first feature ships. If you'd like help setting up that foundation, our [mobile app development](/en/services/mobile-app-development) team can review your architecture, or you can [get in touch](/en/contact).
