Most marketplaces start with a `balance` column on the sellers table. An order is paid, the seller's balance goes up. A refund comes in, it goes down. A payout is sent, it goes to zero. It works until the first time a seller asks "why is my balance 3,140 and not 3,500?" and nobody can answer, because the number was overwritten a hundred times and never explained.

A double-entry ledger solves that problem. It is not accounting software; it is a small set of tables and rules that make every movement of money traceable, balanced and impossible to edit quietly. This article shows how we build one for marketplaces in Laravel.

## Why a balance column breaks

- **Lost updates.** Two jobs read the balance at the same time, each adds its amount, and the second write erases the first.
- **No history.** The column says what the balance is, not how it got there. Support cannot explain it, and finance cannot audit it.
- **Silent edits.** Someone "fixes" a balance with a manual update, and the correction leaves no trace.
- **Nothing to reconcile.** You cannot compare one number with a payment provider's report of hundreds of transactions.

## Accounts, entries and lines

The model has three parts.

- **Accounts** represent where money sits or comes from: each seller's payable account, the platform's commission revenue, gateway fees, money held by the payment gateway (a clearing account), and money in transit to sellers.
- **Journal entries** represent one business event: an order paid, a refund, a payout. Each entry has a type, a reference to its source and a timestamp.
- **Journal lines** belong to an entry. Each line moves an amount into or out of one account.

The rule that makes it double-entry: **the lines of every entry sum to zero.** We store debits as positive amounts and credits as negative ones. Money never appears or disappears; it moves between accounts.

Here is a buyer paying 1,000.00 EGP for a seller's item, with a 10% platform commission and an illustrative gateway fee of 25.00 EGP. Amounts are in piastres:

| Account | Amount |
| --- | --- |
| Gateway clearing | +97,500 |
| Gateway fees | +2,500 |
| Seller payable | −90,000 |
| Platform commission revenue | −10,000 |
| **Total** | **0** |

The seller's payable account now shows a credit of 90,000: what the platform owes them. The gateway clearing account shows what the gateway owes the platform until it settles.

<aside data-callout="info">

**Info:** Agree the list of accounts, and how fees, taxes and refunds are recorded, with your accountant before you build. The structure in this article is the technical part; the accounting treatment is their decision.

</aside>

## Money as integers in minor units

Never store money as a float. `0.1 + 0.2` is not `0.3` in binary floating point, and those errors add up across thousands of lines. Store integers in the currency's minor unit (piastres, halalas, fils) in a `bigInteger` column, keep the currency on every line, and only format for display. Do not mix currencies inside one entry; an entry that involves conversion becomes two balanced entries linked by an exchange account.

## The schema

```php
Schema::create('ledger_accounts', function (Blueprint $table) {
    $table->id();
    $table->string('type'); // seller_payable, platform_revenue, gateway_clearing, ...
    $table->nullableMorphs('owner'); // the seller, or null for platform accounts
    $table->char('currency', 3);
    $table->timestamps();
});

Schema::create('journal_entries', function (Blueprint $table) {
    $table->id();
    $table->string('idempotency_key')->unique();
    $table->string('type'); // order_paid, refund, payout, reversal
    $table->nullableMorphs('source'); // the order, refund or payout
    $table->foreignId('reverses_entry_id')->nullable()->constrained('journal_entries');
    $table->timestamp('posted_at');
    $table->timestamps();
});

Schema::create('journal_lines', function (Blueprint $table) {
    $table->id();
    $table->foreignId('journal_entry_id')->constrained();
    $table->foreignId('ledger_account_id')->constrained();
    $table->bigInteger('amount'); // minor units: debit positive, credit negative
    $table->char('currency', 3);
});
```

## Posting an entry

All writes go through one service. It checks the balance rule, writes the entry and its lines in one transaction, and uses the idempotency key to make retries safe:

```php
public function post(string $key, string $type, string $currency, array $lines): JournalEntry
{
    if (array_sum(array_column($lines, 'amount')) !== 0) {
        throw new InvalidArgumentException("Entry {$key} does not balance.");
    }

    try {
        return DB::transaction(function () use ($key, $type, $currency, $lines): JournalEntry {
            $entry = JournalEntry::create([
                'idempotency_key' => $key,
                'type' => $type,
                'posted_at' => now(),
            ]);

            foreach ($lines as $line) {
                $entry->lines()->create([
                    'ledger_account_id' => $line['account']->id,
                    'amount' => $line['amount'],
                    'currency' => $currency,
                ]);
            }

            return $entry;
        });
    } catch (UniqueConstraintViolationException) {
        return JournalEntry::where('idempotency_key', $key)->firstOrFail();
    }
}
```

Build idempotency keys from the business event, not from random values: `order:1042:paid`, `refund:{provider_refund_id}`, `payout:77`. When a payment webhook is delivered twice, as described in our guide to [payment webhooks in Laravel](/en/blog/payment-webhooks-in-laravel), the second attempt hits the unique index and returns the existing entry instead of paying the seller twice.

## Immutability: corrections are new entries

Lines and entries are never updated or deleted. If an entry was wrong, post a reversal: a new entry with the same lines and opposite signs, pointing to the original through `reverses_entry_id`. Then post the correct entry. The history shows both the mistake and the correction.

Enforce this in more than one place. Throw an exception from the models' `updating` and `deleting` events, and, where your database allows it, connect the application with a user that has no `UPDATE` or `DELETE` permission on the ledger tables.

## Computing balances

An account's balance is the sum of its lines:

```php
$owedToSeller = -(int) $account->lines()->sum('amount');
```

The minus sign is there because a seller's payable account carries a credit (negative) balance. For most marketplaces, summing an indexed column is fast enough for years. When it is not, add a cached balance on the account that is updated in the same transaction as each posting, or periodic balance snapshots. Either way, the lines stay the source of truth, and a scheduled job should recompute balances and alert if the cache disagrees.

## Payouts: one person prepares, another approves

Paying sellers is where real money leaves the platform, so it deserves two people.

1. **Prepare.** A payout record is created for a seller with an amount no larger than what is owed. Inside a transaction, lock the seller's account row with `lockForUpdate()`, recompute the balance, and refuse the payout if it exceeds it. The lock stops two payouts being prepared against the same money at once.
2. **Approve.** A second user with the right permission approves it. A policy enforces that the approver is not the person who prepared it. Approval posts an entry that moves the amount from seller payable to a payouts-in-transit account.
3. **Confirm.** When the bank or payout provider confirms the transfer, post an entry that moves it from in transit to the bank account. If the transfer fails, reverse the approval entry.

Apply the same two-person rule to changes of a seller's bank details. A changed IBAN followed by a large payout is a pattern worth stopping.

<aside data-callout="warning">

**Warning:** Never let a payout be both prepared and approved by the same account, including an admin account. Build the check into the policy, not into the interface.

</aside>

## Reconciliation with the payment provider

The ledger records what your system believes. Reconciliation checks it against what the provider says.

Each day, import the provider's settlement report and match its transactions to entries by the provider's reference. When a settlement reaches your bank, post an entry that moves the amount from gateway clearing to the bank account. For a fully settled period, the gateway clearing account should return to zero. Anything that does not match, such as a payment the provider recorded but you did not, a fee different from the expected one, or a refund on one side only, goes into a review queue for a person to resolve with a correcting entry.

How seller balances, commissions and payouts fit into the wider system is covered in our article on [multi-vendor marketplace architecture](/en/blog/multi-vendor-marketplace-architecture).

## Where to start

- Stop writing to the balance column; derive it from lines instead.
- Create the three tables and one posting service that enforces zero-sum and idempotency.
- Post entries from the events you already have: payments, refunds, payouts.
- Add the two-person payout flow and a daily reconciliation job.
- Review the account list with your accountant.

If you are planning a marketplace or untangling an existing one, our [web development](/en/services/web-development) team builds these systems, and you can [request a free estimate](/en/quote).
