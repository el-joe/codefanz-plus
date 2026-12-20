Cash on delivery (COD) is still how many customers in Egypt and across the Gulf prefer to pay, especially for a first order from a store they do not know yet. Removing it usually costs sales. Keeping it without controls costs money in a quieter way: parcels shipped to people who never meant to buy, return shipping on refused deliveries, stock tied up for days, and cash that sits with couriers longer than anyone tracks.

None of these losses is inevitable. They come from treating COD as "an order that has not been paid yet" instead of as a payment method with its own workflow. This article describes that workflow as we build it for stores in the region: confirmation before shipping, limits for new customers, partial prepayment, handling refusals and returns, courier cash reconciliation, risk signals, and when to nudge customers towards paying online. Our article on [designing checkout for MENA](/en/blog/designing-checkout-for-mena) covers the checkout screen itself; this one goes deeper into the operations behind it.

## Confirm before you ship

An unconfirmed COD order is a request, not a sale. It should not reserve courier capacity, and in many stores it should only hold stock for a limited time.

Pick the confirmation method by order value and customer history:

- **WhatsApp or SMS with a confirmation link:** cheap and fast, and the default for most orders. Include the order summary, total and delivery address, with buttons to confirm, edit or cancel.
- **OTP at checkout:** verifies that the phone number is real and belongs to the person ordering. It catches typos and fake numbers before the order exists.
- **A short phone call:** for large orders, first orders above a threshold, or orders with risk signals. A call also catches wrong addresses and customers who ordered by mistake.

Give unconfirmed orders a deadline. If there is no confirmation within it, cancel automatically and release the stock. Track confirmation rates per channel, because they tell you which method works for your customers better than any guess.

<aside data-callout="tip">

**Tip:** Send the confirmation from the same number and name customers will see on later messages. A confirmation from an unknown number looks like spam and is ignored.

</aside>

## Limits for new customers

A first-time customer with no history is where most COD risk sits. Reasonable controls:

- **A maximum COD order value** for customers with no completed orders. Above it, offer card or wallet payment, or ask for partial prepayment.
- **A limit on open COD orders per phone number,** so one number cannot have several unpaid parcels in transit at once.
- **Restricting COD on certain products,** such as high-value electronics or items that are hard to resell after a return.
- **Raising limits with history.** After a few completed and paid deliveries, the customer earns higher limits automatically.

Express the rules in one place so support, checkout and the admin panel all apply them the same way:

```php
final class CodEligibility
{
    public function check(Customer $customer, Cart $cart): CodDecision
    {
        if ($customer->hasRefusedDeliveriesSince(now()->subMonths(6))) {
            return CodDecision::prepaidOnly('previous_refusal');
        }

        if ($customer->openCodOrders()->count() >= config('cod.max_open_orders')) {
            return CodDecision::prepaidOnly('too_many_open_orders');
        }

        $limit = $customer->completedOrders()->exists()
            ? config('cod.limit_returning')
            : config('cod.limit_new');

        return $cart->totalMinor() > $limit
            ? CodDecision::partialPrepayment('above_limit')
            : CodDecision::allowed();
    }
}
```

The class and method names are illustrative. Keep limits in configuration, store amounts in minor units, and log the reason for every decision, so support can explain to a customer why COD was not offered.

## Partial prepayment or a delivery fee upfront

Asking the customer to pay something online before shipping changes behaviour more than any other control: someone who has paid even the delivery fee rarely refuses the parcel. Common options:

- **Pay the delivery fee online,** the rest in cash on delivery.
- **A fixed deposit or a share of the total** for orders above the COD limit.
- **A COD fee** shown clearly at checkout, with the option to avoid it by paying online.

Each of these needs a clear explanation at checkout and correct handling in your system. A partially prepaid order has two payments: one online, confirmed by the gateway, and one in cash, confirmed by the courier. Model them as separate payment records against the same order, not as a single "paid" flag. Whether a COD fee or deposit is allowed, and how it must be shown, can depend on local consumer-protection rules; check them with your legal adviser.

## Refused deliveries and return costs

A refused delivery costs you outbound shipping, return shipping, handling, and the time the stock was unavailable. Track it as a cost, not just a status.

- Record a refusal reason from the courier: not reachable, wrong address, changed mind, no cash, damaged parcel.
- Report refusals by reason, product, city, courier and acquisition channel. A campaign that brings many COD orders and many refusals may be losing money even when its "orders" look good.
- Feed refusals back into eligibility. A customer who refused without a good reason should be offered prepaid methods next time.
- Agree with your courier how many delivery attempts they make and how fast returns come back, and check that they do.

<aside data-callout="warning">

**Warning:** Do not put a returned parcel back into sellable stock until someone has checked it. Couriers' "returned" status means it left the customer, not that it is undamaged and back on your shelf.

</aside>

## Courier cash custody and daily reconciliation

Once a courier collects cash, it is your money held by someone else. It needs the same care as card payments.

- For every delivered COD order, record the amount the courier reports as collected and when.
- Import the courier's settlement statement and match it line by line against delivered orders: amount, order ID and date.
- Flag differences immediately: orders marked delivered but missing from the statement, amounts that do not match, and settlements later than the agreed cycle.
- Track the total cash outstanding per courier per day. That number should be visible to finance, not buried in a spreadsheet.

Recording each collection and settlement as entries in a ledger, rather than flipping order flags, makes this much easier to audit. Our article on a [double-entry ledger for marketplaces](/en/blog/double-entry-ledger-for-marketplaces) explains that approach.

## Risk signals worth checking

No single signal proves fraud or a likely refusal, but several together justify a phone call or a prepayment request:

- a phone number already linked to refused or cancelled orders;
- a new account placing a large order in its first minutes;
- an address that is incomplete or does not match the selected city;
- several orders to one address under different names or numbers;
- unusual quantities of a single product;
- orders arriving in bursts from the same device or network.

Start with simple, explainable rules and review them monthly against actual refusals. Rules you cannot explain to a support agent are hard to tune and hard to defend to customers.

## When to nudge customers to pay online

You do not need to remove COD to reduce it. Make paying online the easier choice:

- show card, wallet and instalment options first and make them fast, with saved cards for returning customers;
- remove the COD fee for online payment, or offer a small, clear benefit such as faster dispatch;
- after a customer's first successful COD order, invite them to save a payment method next time;
- for orders above the COD limit, present online payment as the normal path, not as a penalty.

Make sure online payment is reliable before you push customers to it. A failed payment followed by "try COD instead" teaches them the opposite.

## Where to start

- Confirm every COD order before it enters fulfilment, with a deadline and automatic cancellation.
- Set COD limits for new customers and keep the rules in one class with logged reasons.
- Offer prepaid delivery fees or deposits above the limit.
- Record refusal reasons and report them by product, city, courier and campaign.
- Reconcile courier settlements daily and track outstanding cash per courier.
- Make online payment the easiest option at checkout.

If you want these controls built into your store, our [e-commerce development team](/en/services/ecommerce-development) works on exactly this.
