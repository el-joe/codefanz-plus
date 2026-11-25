An offline-first Flutter app treats the network as an optimisation, not a requirement. The app reads from and writes to a local database, and a sync process moves changes to and from the server whenever it can. Done well, users barely notice when the connection drops in a lift, a warehouse or a rural road.

Done badly, offline support creates duplicated records, silently lost edits and "it saved on my phone but not on the dashboard" support tickets. This guide walks through the decisions that prevent those surprises, from the local database to the API on the server.

## Decide what must work offline

Offline-first is not all-or-nothing. Start by listing the user journeys and marking each one:

- **Must work offline:** for example, a field agent recording a visit, or an employee checking in from a site with poor coverage.
- **Read-only offline:** showing cached data, such as a product catalogue or yesterday's schedule.
- **Online only:** payments, password changes, anything that needs a real-time server decision.

This list drives the data model. Records that can be created offline need client-generated IDs, a sync status and a conflict strategy. Online-only features need clear messaging when the device is disconnected, not a spinner that never ends.

## Choose a local database

You need structured storage that survives restarts and supports queries. Common options in the Flutter ecosystem:

| Option | What it is | Notes |
| --- | --- | --- |
| sqflite | A plugin exposing SQLite | Mature and simple; you write SQL and mapping yourself |
| drift | A typed layer on top of SQLite | Generated code, migrations and reactive queries |
| Isar / Hive | NoSQL object stores | Convenient, but check current maintenance status on pub.dev before adopting |

For data that has relations and needs reliable migrations, a SQLite-based option is usually the safer default. Whatever you choose, check the package's recent releases and issue activity on pub.dev, because a local database is hard to replace once real user data lives in it.

## Read locally, write to an outbox

The core pattern has two halves:

1. **Local-first reads.** The UI always renders from the local database, ideally through a stream so it updates when sync brings in new data. The network never blocks a screen.
2. **Outbox writes.** Every change is written to the local table *and* recorded as an entry in an outbox table in the same transaction. A sync process sends outbox entries to the server later.

Each record gets an ID generated on the device, typically a UUID (for example with the `uuid` package), so it can be created offline and referenced by other records before the server has ever seen it. The outbox entry gets its own UUID too, which the server uses to recognise retries.

```dart
enum OutboxStatus { pending, failed }

class OutboxEntry {
  const OutboxEntry({
    required this.id,
    required this.entity,
    required this.entityId,
    required this.operation,
    required this.payload,
    required this.createdAt,
    this.attempts = 0,
    this.status = OutboxStatus.pending,
  });

  final String id; // UUID generated on the device
  final String entity; // e.g. 'visit'
  final String entityId; // client-generated UUID of the record
  final String operation; // 'upsert' or 'delete'
  final Map<String, Object?> payload;
  final DateTime createdAt;
  final int attempts;
  final OutboxStatus status;
}
```

## Sync when connectivity returns

### Triggers

Run the sync loop on app start, when the app returns to the foreground, after each local write, and when connectivity changes. The `connectivity_plus` package reports the network type (Wi-Fi, mobile, none), but it does not tell you whether the internet is actually reachable: a device can be on a captive-portal Wi-Fi with no real access. Treat a connectivity event only as a hint to try, and let the actual request decide. Recent versions of the package emit a list of results:

```dart
Connectivity().onConnectivityChanged.listen((results) {
  if (!results.contains(ConnectivityResult.none)) {
    syncService.flush();
  }
});
```

### The loop

A sketch of the push-then-pull loop, where `OutboxRepository` and `SyncApi` are your own classes:

```dart
class SyncService {
  SyncService(this._outbox, this._api);

  final OutboxRepository _outbox;
  final SyncApi _api;
  bool _running = false;

  Future<void> flush() async {
    if (_running) {
      return;
    }
    _running = true;
    try {
      for (final entry in await _outbox.pending()) {
        try {
          await _api.push(entry); // idempotent on the server
          await _outbox.remove(entry.id);
        } on SyncNetworkException {
          return; // offline again: retry on the next trigger
        } on SyncRejectedException catch (error) {
          await _outbox.markFailed(entry.id, error.message);
        }
      }
      await _api.pullChangesSince(await _outbox.lastCursor());
    } finally {
      _running = false;
    }
  }
}
```

Entries are sent in order, a network failure stops the loop without losing anything, and a validation rejection marks that entry as failed so it does not block the queue forever. Add exponential backoff for repeated failures.

## Handle conflicts deliberately

Two devices can edit the same record while offline. Pick a strategy per entity, not one for the whole app:

- **Last write wins:** the most recent change overwrites. Simple, acceptable for personal data such as notes or preferences. Use server-received time or a version number, not the device clock, which users can change.
- **Server authoritative:** the server decides and the client accepts the result. Right for stock levels, balances and approvals.
- **Field-level merge:** track which fields changed and merge non-overlapping edits. More work, but useful when several people update different parts of the same record.

<aside data-callout="tip">

**Tip:** Whatever you choose, show the user when their change was overridden. A silent overwrite feels like data loss even when the logic was correct.

</aside>

## Design the server API for sync

The client is only half of the system. A Laravel backend that supports sync well usually provides:

- **Idempotent upserts:** `PUT /api/visits/{uuid}` creates or updates the record with that ID. Sending the same request twice has the same effect as sending it once, so retries are safe.
- **An `updated_since` cursor:** the client asks for everything changed after its last cursor and stores the new cursor returned by the server. Base it on server time or a sequence, and handle ties so records with the same timestamp are not skipped.
- **Tombstones for deletes:** use soft deletes so a pull can tell the client a record was removed. A hard-deleted row simply disappears and offline devices never learn about it.

```php
public function upsert(UpsertVisitRequest $request, string $uuid): VisitResource
{
    $visit = Visit::withTrashed()->updateOrCreate(
        ['id' => $uuid, 'user_id' => $request->user()->id],
        $request->validated(),
    );

    return new VisitResource($visit);
}
```

This assumes UUID primary keys (the `HasUuids` trait) and `SoftDeletes` on the model. Our [API development service](/en/services/api-development) covers this kind of backend design.

## Show sync state in the UI

Users trust offline apps when the app is honest about state. Useful patterns:

- A small "pending sync" badge on records that exist only on the device.
- A clear "failed" state with the reason and a retry action.
- A global indicator when the app is offline, without blocking work.
- Never showing a success message that implies the server has the data when it does not.

## Test it like users will break it

Automated tests should cover the outbox and conflict rules with a fake API. Then test manually with airplane mode: create, edit and delete records offline, kill the app, restart it, reconnect, and confirm the server matches. Repeat on two devices editing the same record, and on a slow or unstable network where requests time out halfway.

## Where to start

Begin with the list of journeys that must work offline, then design the IDs, outbox and API contract before building screens. If you are also deciding how screens react to synced data, our post on [Flutter state management](/en/blog/flutter-state-management) is a good companion. When you are ready to plan an offline-capable app, our [mobile app development team](/en/services/mobile-app-development) can help.
