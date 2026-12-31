# Woocom — One-day launch contract
**Date:** 2026-12-31 (Australia/Sydney)  
**Status:** SPECIFIED; not built, tested or published  
**Repository:** https://github.com/ibrahimraja2324/woocom  
**Release target:** An installable, honestly described WooCommerce plugin and a public purchase/download listing **today (31 December 2026)**, conditional on passing security and functional gates. Never claim release without evidence.

## 0. Binding priority and stop rule
Safety, law, explicit user instructions > this project's release contract > Ibrahim's Thinking & Execution OS v2.0. This is the lean one-day adaptation of the prior Wildshard/Yardfold specification discipline: stable requirement IDs, explicit acceptance tests, a single release gate, factual progress, no speculative expansion.

**One working day, not a multi-week specification programme.** Aim for ~6 hours total including build, tests, packaging and listing; this is a planning cap, not a promise of completion. Reserve ~45 minutes for market comparison and ~90 minutes for verification/release. If the day ends before gates pass, publish neither an unsafe plugin nor false claims. Report exact blocker and best working artifact. No infrastructure project, SaaS backend, license server, subscriptions, AI features, autonomous agents or mobile app.

## 1. Business thesis and falsification — GATE C0 before product build
**Buyer:** small WooCommerce store operators repeatedly receiving supplier wholesale price CSVs.
**Job:** safely change retail prices based on supplier costs without manipulating WooCommerce's general product data.
**Initial price hypothesis:** US$29 one-time, subject to demonstrated differentiated value. Free development tools and customer-hosted execution; marketplace fees and tax still apply.
**Status of demand:** unverified; no customers, sales, conversion or willingness to pay established.

**Known competing substitutes (checked 2026-12-31):**
- WooCommerce built-in product CSV import already updates products by SKU/ID: https://woocommerce.com/document/product-csv-importer-exporter/
- WooCommerce Price and Stock Import supports preview and stock/price changes: https://woocommerce.com/document/price-stock-import/
- **EmberPrice** free already offers CSV/XLSX supplier import, margin rules, preview and snapshot rollback: https://en-gb.wordpress.org/plugins/emberprice/
- **Pihlfelt Cost & Margin Pricing** has a free supplier CSV import, preview, pricing rules and a separate paid tier: https://wordpress.org/plugins/pihlfelt-cost-margin-pricing-for-woocommerce/

Therefore **do not claim this workflow is missing**, or that SKU mapping, margin/markup, preview or rollback alone warrant a paid product. These were the original planned differentiators and have been substantially invalidated.

**30–45 minute commercial gate:** Inspect exact free competitor current feature lists, pricing, review complaints and 2 independent buyer-originated signals. Identify one *meaningful* paid-worthy gap, a reachable sales channel and a plausible reason to buy instead of installing EmberPrice. Record original URLs, buyer dates, evidence and substitute comparison in `docs/market-gate.md`. If no such gap exists **STOP commercial product development for this concept**. Do not invent features to justify sunk work. Either (a) release a clearly labelled free technical prototype/test artifact within the day (not falsely advertised as novel) if useful, or (b) park this idea and choose a different opportunity in a separate decision. A launch deadline does not override C0. No speculative outreach or payments without instruction.

## 2. Conditional v1 product contract
**Only if C0 survives**: build the smallest distinct benefit found in C0, using WooCommerce-native PHP APIs, with the baseline safe workflow below. A scoped feature replacement is permitted if C0 establishes a materially better gap; document the change. The initial working title `Woocom Supplier Price Guard` is provisional and not yet a claim to uniqueness.

| ID | Requirement | Observable acceptance |
|---|---|---|
| CORE-01 | Admin-only plugin, no external infrastructure | WooCommerce missing: clear admin notice and no fatal; product settings restricted to authorised users. |
| CORE-02 | CSV ingest for SKU and supplier unit cost, explicit currency/tax assumption | Sample UTF-8 CSV with headers, quoted commas and invalid rows yields exact recognized/skipped/errors counts; reject excessive size, unsafe content, duplicate SKUs and ambiguous mapping. |
| CORE-03 | Deterministic pricing | Price = supplier cost × (1 + markup %) when using markup; margin % uses cost ÷ (1 - margin %) if enabled; disallow margin >=100%; consistent decimal handling and optional price floor. Display exact formula and rounding. |
| CORE-04 | Preview / dry run | Row-by-row matched SKU, current regular price, proposed price, change %, skipped reason; preview performs **zero writes**. |
| CORE-05 | Explicit confirmation | Apply exactly the previewed rows only after nonce+capability checks; recompute/revalidate at apply and refuse stale previews if price/product changed. Never auto-create products. |
| CORE-06 | Safe data changes | Use WooCommerce product CRUD; do not write stock, sale prices, taxes, title, SKU, order or customer information. Product variations supported only if tested; otherwise clearly excluded at release. |
| CORE-07 | Rollback | Before update persist prior regular prices, product IDs, timestamps, job IDs; provide safe, user-confirmed rollback for last committed job, rejecting conflicting subsequent external changes instead of overwriting them. |
| CORE-08 | Fail visibly | Invalid cost, missing SKU, zero/negative price, duplicates, missing product, permissions errors and interrupted updates produce actionable counts; no misleading all-success banner. |
| SEC-01 | WordPress security | Each mutation checks capability and nonce, sanitises and escapes, validates file type/size, forbids arbitrary file-path access; no secrets, network callbacks or telemetry. |
| SHIP-01 | WordPress ZIP | Correct plugin header, version, uninstall behavior, README, screenshot(s), sample CSV and license; ZIP installs/activates on a fresh WordPress+WooCommerce test site. |
| SHIP-02 | Honest marketing | Public listing states supported versions, exact scope and limitations, no unsupported customer testimonials or promises; refund/support terms, rights and payment disclosure. |
| SHIP-03 | Evidence | Attach/generate test outcomes for one simple SKU, one variable/variation SKU if claimed, bad CSV, stale preview, unauthorized requests, partial failure, rollback conflict and activation with WooCommerce disabled. |

## 3. Architectural constraints
WordPress plugin in PHP with simple wp-admin forms and native HTML/CSS/JS as needed. Use standard WordPress nonce/capability controls, WooCommerce `wc_get_product_id_by_sku`, `wc_get_product`, `get_regular_price`, `set_regular_price`, `save`; guard APIs by checking WooCommerce active. Compute and display pricing with decimal-safe handling; test edge cases for rounding, taxes, margins, duplicates and idempotence. Do not use raw SQL to mutate WooCommerce products. No activation-time external request. No personal/customer/order data exports. No paid dependencies. No mandatory accounts or subscriptions.

Use a bounded dataset for v1 (for example 250 rows maximum with clear limit) to avoid timeouts and unsafe unbounded processing. Persist preview state server-side with limited lifetime and tie it to the administrator; reject changed/stale data. Avoid a sophisticated job engine today. If reliable transaction-level rollback cannot be delivered within the release cap, **do not enable destructive updates**; offer preview/export only and state that limitation. An exported CSV is not equivalent to full site backup.

## 4. One-day implementation sequence (conditional on gate C0)
| Stage | Budget | Done when |
|---|---:|---|
| A: competitor/customer gap | 30–45m | C0 documented with advance/stop decision |
| B: plugin scaffold + deterministic calculator | ~60m | plugin activates and pure pricing unit tests pass |
| C: CSV matching, safe preview + admin UI | ~75m | zero-write preview and invalid-row tests pass |
| D: apply/revalidation + rollback | ~75m | state-changing flows pass critical tests |
| E: local WooCommerce integration and packaging | ~60–90m | ZIP installs; test evidence captured |
| F: listing/distribution | remaining time | real link to accessible listing with truthful claims |
No stage is allowed to spawn an architecture rewrite, a general platform or another specification cycle. Reserve verification time. Stop at first hard security gate failure.

## 5. Release gates and result terminology
- **Spec complete** = this contract written; NOT an app.
- **Built** = working code committed; not proof of installation.
- **Verified** = actual WordPress + WooCommerce environment tested including failure paths.
- **Packaged** = versioned ZIP installation verified.
- **Listed** = a public page with working checkout/download; account/KYC approval may block this.
- **Launched** = listed + verified ZIP + working fulfillment + truthful customer-facing description. Free prototype is not a commercial launch.
- **Commercially validated** = independent paying customer/repeat demand, not a website listing.

**Hard blockers:** product-changing operation without capability+nonce, inability to reliably preview intended mutations, silent price corruption, bad rollback overwriting outside edits, untested claim about variations, no WooCommerce integration test or unverified ZIP. Diminishing returns: after two unproductive investigation cycles, stop and ship only what is actually safe; do not add enhancements to justify delay.

## 6. ChatGPT Instant operating instruction
Implement a complete bounded vertical slice, not a prose-only plan. Work directly in this repo, inspect state before edits, commit working milestones with tests, give exact user commands for Arch Linux/Docker as needed, and distinguish tested vs assumed. On continuation: execute the highest-priority unblocked task; do not expand the spec. Preserve changes and report failures. The user runs external setup/payment/marketplace actions; do not claim they occurred. No new expense or outreach without authority.

## 7. Current verified state (2026-12-31)
- GitHub repository exists, public, **empty** before this spec was written.
- Live competitor research found substantial free product overlap (links above). C0 is unresolved.
- No code, tests, ZIP, paying users or distribution listing have yet been verified.
- Immediate next task: **C0**. Record evidence, decide advance vs stop, then begin code only if it survives.
