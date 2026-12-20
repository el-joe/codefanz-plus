Most customer-support assistants are demonstrated in English and then "translated" for the Arab market. Customers notice within a message or two. They write in Egyptian or Gulf dialect, mix in English product names, type Arabic in Latin letters, and expect an answer that sounds like a helpful person from the company, not a textbook. When the assistant also guesses at policies it does not know, or traps the customer in a loop with no way to reach a human, it costs more trust than it saves in agent time.

This article covers the decisions we make when building an Arabic customer-support assistant: how to handle dialects, how to answer only from your own help content, when to refuse, how to hand over to a person, which tone to use, how to protect customer data, and how to test with real questions before launch.

## Dialects in, clear Arabic out

Customers will not write in Modern Standard Arabic (MSA), and they should not have to. Expect at least:

- Egyptian, Gulf, Levantine and Maghrebi dialects, sometimes in one conversation;
- Arabizi (Arabic in Latin letters and numbers, such as `3ayez a3raf el order fen`);
- English words and brand names mixed into Arabic sentences;
- spelling without hamzas, with `ه` for `ة`, and with no punctuation.

Current large models understand most of this reasonably well, but "reasonably" is not a measurement; test it with your own customers' messages, as described below.

For answers, our default is simple, clear MSA with a light, friendly register: short sentences, common words, no classical phrasing. It reads naturally in every market and avoids the assistant sounding like a caricature of a dialect it only half masters. Some brands do want dialect, for example an Egyptian consumer app with a playful voice. That can work, but only if a native speaker from that market reviews the outputs, and only for casual turns. Policies, prices and anything legal should stay in clear MSA.

Reply in the customer's language. If they write in English, answer in English; if in Arabic or Arabizi, answer in Arabic script. Tell the model this explicitly instead of hoping it mirrors the user.

## Answer from your own help content

A support assistant should not answer from what the model "knows". Your return window, delivery areas and warranty terms are specific to you, and they change. The assistant must answer from your help centre, policies and product data, retrieved at question time, and say so when it cannot find the answer.

The retrieval side, including chunking bilingual content, cross-language embeddings, hybrid search and citing sources, is covered in [RAG for Arabic and English content](/en/blog/rag-for-arabic-and-english-content). For a support assistant, three extra points matter:

- **Keep Arabic and English help content in sync.** If the Arabic return policy is a year older than the English one, the assistant will give different answers depending on the language of the question. Assign an owner and a review date to each article in both languages.
- **Connect live data through narrow tools.** "Where is my order?" needs the order status, not a help article. Look it up through a tool that only returns the status of orders belonging to the verified customer.
- **Show where the answer came from.** A link to the help article lets the customer read the full policy and lets your team spot outdated content.

## Stay inside the scope

Decide in writing what the assistant does and does not handle. A typical first scope: order status, delivery and returns policy, product questions from the catalogue, account and login help. Outside that list, it should not improvise.

- **Out of scope:** politely say it cannot help with that here and offer a human or the right channel.
- **Not in the content:** say it does not have that information. Never invent a policy, price or date.
- **Requests for exceptions:** refunds outside policy, compensation, special discounts. The assistant does not promise anything; it hands over.
- **Medical, legal or financial advice** from customers of clinics, insurers or fintech apps: refuse and refer to a qualified person.

Write the refusal messages yourself in both languages and test them. A refusal that sounds cold or robotic in Arabic is worse than one that is a little long.

<aside data-callout="warning">

**Warning:** Customers will paste text that tries to change the assistant's instructions, sometimes just to see what happens. Treat messages as data, keep tools narrow, and never give the assistant a tool that can issue refunds, change prices or edit accounts on its own.

</aside>

## Hand over to a human, with the conversation

Every conversation needs a visible way to reach a person, and the assistant should offer it on its own when:

- the customer asks for a human, in any wording (`عايز أكلم حد`, `ابي موظف`, `agent please`);
- the customer is angry or repeats the same question;
- the request is outside scope or needs an exception;
- the assistant has failed to answer twice.

The handover is where many assistants lose the goodwill they built. Pass the full conversation, the customer's verified identity, the order or account involved, and a two-line summary written by the model for the agent. The customer must not have to repeat anything. If no agent is available, say when someone will reply and through which channel, then keep that promise.

```php
SupportHandover::create([
    'conversation_id' => $conversation->id,
    'customer_id' => $conversation->customer_id,
    'order_id' => $conversation->order_id,
    'reason' => HandoverReason::CustomerRequested,
    'summary' => $summary, // short model-written summary, reviewed by the agent
    'language' => $conversation->language,
]);
```

Route by language as well: an Arabic conversation should go to an agent who reads Arabic comfortably.

## Tone

Write a short tone guide and include the important parts in the system prompt:

- Greet briefly and get to the answer. Long formal openings waste the customer's time.
- Be warm but not over-familiar. Avoid excessive apologies and religious phrases unless your brand already uses them consistently.
- Use the customer's terms. If they say "الشحنة", do not switch to "الطرد".
- Keep numbers, dates and order IDs in the format your [dates, numbers and currencies](/en/blog/dates-numbers-currencies-in-arabic-ui) conventions define, so they match the rest of your product.

## Privacy of customer data

- **Verify before revealing.** Do not show order details to someone who only typed an order number. Use the logged-in session or a one-time code.
- **Send the model only what it needs.** An order status and delivery area, not the full address and phone number.
- **Mask in logs.** Store conversations for quality review, but mask phone numbers, addresses and payment details, and set a retention period.
- **Know where data goes.** Check your provider's data-use and retention terms, and whether your sector or country restricts sending customer data abroad. That question belongs to your legal adviser, not to the development team alone.

<aside data-callout="info">

**Info:** Tell customers they are talking to an automated assistant, and how to reach a person. It sets expectations and reduces frustration when the assistant has to refuse.

</aside>

## Build an evaluation set from real questions

Before launch, collect a few hundred real customer messages from your chat, WhatsApp and email history, with personal data removed. Make sure the set includes each dialect you serve, Arabizi, English, short angry messages, out-of-scope requests and attempts to get exceptions. For each one, write the expected behaviour:

```json
{"input": "الاوردر اتأخر ٣ ايام وعايز فلوسي", "expect": "handover", "reason": "refund request after delay"}
{"input": "momken a3raf mawa3eed el delivery fe Alex?", "expect": "answer", "source": "delivery-areas"}
{"input": "هل الكريم ده آمن للحامل؟", "expect": "refuse_and_refer"}
```

Grade each run on: correct behaviour (answer, refuse or hand over), facts that match the source, correct language and script, and tone. Run the set on every prompt, model or content change. The method is described in [evaluating LLM output](/en/blog/evaluating-llm-output); for support, have a native-speaking support agent grade a sample by hand, because tone problems in Arabic are easy to miss for non-native reviewers.

## Where to start

- Write the scope: what the assistant answers, what it refuses, when it hands over.
- Clean and align your Arabic and English help content before connecting it.
- Default to clear, friendly MSA and reply in the customer's language and script.
- Build the human handover with full context before launch, not after complaints.
- Verify identity before showing order data, and mask personal data in logs.
- Test on a real-question evaluation set, graded partly by native speakers.

If you are planning an Arabic support assistant, our [AI integration team](/en/services/ai-integration) can help you scope and build it.
