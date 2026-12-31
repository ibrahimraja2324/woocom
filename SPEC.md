# PackSplit — one-day launch contract
2026-12-31 Sydney. Supersedes supplier price updater (rejected; see docs/market-gate.md).
Approved direction: bounded commercial experiment, US$19 price hypothesis; demand and paid differentiation remain unverified. Prior discussion identified warehouse workload imbalance and competing assignment tools; no claim of uniqueness. No further broad research before prototype.
## Scope and acceptance
PS-001: Read processing orders via wc_get_orders, oldest ID first, maximum 200 per batch; visibly report remaining orders.
PS-002: 1–20 packers, selectable order count, net item quantity or order lines.
PS-003: deterministic largest-first assignment to least-loaded packer; tie-break by order ID and packer index. No claim of optimality.
PS-004: each eligible order exactly once per generated batch; exclude empty/refunded lines; report excluded orders. No cross-batch deduplication; warn against overlapping print runs.
PS-005: printable per-packer sections with order number, product name, SKU, variation description and net quantity; no prices, addresses or customer names. Missing SKU visible. No employee accounts.
PS-006: admin-only manage_woocommerce capability, nonce for generation, escaped output, no external requests, no persistent assignments, no order/inventory writes. No completion tracking.
PS-007: activate safely without WooCommerce; use native order APIs; test legacy and HPOS before claiming compatibility.
PS-008: tests for deterministic balancing, unique assignment, totals, empty input, invalid controls, refunds, permissions, print and no writes. Actual WooCommerce integration and installable ZIP mandatory before paid listing.
## Deadline
One day total, three hours implementation budget; reserve time for integration, packaging and listing. No paid tools, infrastructure, subscriptions, speculative features or extra specification cycles. If gates fail, report blocker rather than publish unsafe software. User handles external marketplace account and checkout. Public repo: source visibility is not a paid access mechanism; commercial distribution and licensing must be resolved before sale.
## State
Specification only until implementation is committed and tested. Commercial validation requires real customer evidence, not a listing.
