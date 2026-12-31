# PackSplit — Phase 1 release contract
2026-12-31. Approved scope selection; implementation activation requires explicit approval of local persistence, budget and replacement of SPEC.md/AGENTS.md. Existing prototype remains read-only until then.

## Commercial boundary
US$49 one-time price hypothesis, future released updates, no mandatory external services, zero upfront spend. No paid commitments or publication without approval. Direct buyer demand and distribution remain unverified; validate with two independent relevant buyer signals or one funded commitment before substantial implementation. Prior research claims require source verification. No claim of uniqueness or measured savings.

## Release acceptance
- R01 (ORD): select processing orders by default, date/status/product/SKU filters, manual inclusion/exclusion, oldest first, bounded 200 orders with remaining count. Native WC APIs; exclude virtual and nonpositive net quantities, flag missing identifiers.
- R02 (ALC): deterministic whole-order allocation, 1–20 stations, existing order/item/line metrics, stable tie breaks, no lost or duplicate eligible orders.
- R03 (ALC): configurable nonnegative effort coefficients for order/line/unit, positive relative station capacity; reject invalid/all-zero effort settings. Balance estimated load divided by capacity; display estimates, not measured time. Benchmark sequential, round-robin and existing largest-first methods on identical synthetic orders; report makespan and imbalance, no guaranteed improvement.
- R04 (OPS): preserve common-scale allocation map, accessible labels, totals and print layout.
- R05 (ALC): move whole orders in draft, recalculate totals, preserve confirmed assignments except explicit authorised reassignment with audit record and version check.
- R06 (BAT/DAT): plugin-owned local tables, unique batch IDs, draft/active/completed/cancelled states, explicit confirmation, multiple nonoverlapping active batches, native admin authentication. Versioned migrations and retained records on deactivation.
- R07 (BAT/DAT): atomic active order reservations with unique order key; all-or-nothing confirmation; concurrent conflicting confirmations must not duplicate assignments. Release reservations on completion/cancellation; warn and require explicit confirmation before reusing previously completed orders.
- R08 (ORD/EXC): snapshot order identity, status, item identities and net quantities; revalidate on activation, reopening, export and completion; changed/cancelled/refunded orders visibly blocked until supervisor reviews and revalidates. Printed/exported copies cannot be recalled; include batch/version and generation timestamp.
- R09 (PAK/OPS): printable per-station order number, product, SKU, variation, net quantity; no prices, addresses, names or unnecessary PII. Verify page breaks and readability.
- R10 (INT): per-station CSV with same minimal fields, correct quoting and spreadsheet formula injection protection, capability checks, no external export service.
- R11 (BAT/DAT): admin-only batch completion/cancellation, explicit confirmation, atomic reservation release, recover after restart, history and authorised retention/deletion, backup and uninstall guidance. Completion means supervisor confirms batch work finished, not WC shipment or payment status.
- R12 (SEC/QUA/DST): native manage_woocommerce and nonce checks on every protected action; server-side validation, contextual escaping, prepared queries, record-level access, idempotency/version checks. Real HPOS and legacy integration tests, concurrent conflict and interruption tests, no WC order/inventory/financial mutations, no mandatory external requests. Test actual release ZIP, safe missing-WC activation, upgrades and print. Document tested versions, licence, support limits, recovery and installation.

## Explicit exclusions
Consolidated picking, worker accounts/digital packing workspace, scanning, routing, analytics, shipping integrations and other platforms deferred. No cloud, paid dependencies, mandatory licence checks or automatic WooCommerce status changes.

## Execution order and stop rule
1. Verify direct buyer evidence and distribution path; use existing prototype for demonstration. No outreach without authorisation.
2. Obtain explicit activation of persistence and bounded implementation budget; replace old execution contract only then.
3. Implement R01–R05, then R06–R08/R11 transaction and recovery core, then R09–R10, then R12 release gates.
4. Stop on budget exhaustion or unresolved critical defect; no scope expansion. Commercial publication requires separate approval.
