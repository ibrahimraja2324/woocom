# PackSplit — progressive product specification

Approved 2026-12-31. This document records product direction, not authorisation to implement future capabilities. Existing SPEC.md and AGENTS.md remain the implementation and release contract until explicitly superseded. Release is on hold pending Phase 1 definition.

## Approved product identity

- PRD-001 — Lightweight warehouse fulfilment system.
- PRD-002 — Growing warehouses with multiple packers.
- PRD-003 — WooCommerce first, other platforms later if justified.
- PRD-004 — Entirely customer-hosted with no mandatory external services.
- PRD-005 — One comprehensive product with progressive releases.
- PRD-006 — Define and implement a complete minimum commercially compelling workflow.
- PRD-007 — One-time purchase including future updates.

## Constraints

Preserve zero upfront expenditure, privacy, security and current read-only implementation boundaries until explicitly revised. No publication or paid commitments. Future persistence or order mutation requires explicit approval and acceptance criteria. Demand, differentiation, pricing and distribution remain unverified. Phase assignments are provisional until approved; no speculative implementation.

## Approved order ingestion

- ORD-001 — Processing by default, with configurable eligible statuses.
- ORD-002 — Automatic selection plus manual inclusion and exclusion.
- ORD-003 — Filter by date, status, shipping method, product and SKU.
- ORD-004 — Oldest first by default with manual priority overrides.
- ORD-005 — Configurable bounded batch size with pagination.
- ORD-006 — Capture a batch snapshot and detect subsequent order changes.
- ORD-007 — Physical products with positive unrefunded quantities.
- ORD-008 — Product name, SKU, variation, image and available barcode.
- ORD-009 — Include identifiable order items and visibly flag missing information.
- ORD-010 — Keep each customer order assigned to one packer.

Implementation phases and persistence architecture remain undecided. Configurable statuses must not bypass eligibility or refund checks.

## Approved allocation and batch management

- ALC-001 Existing metrics plus configurable estimated effort
- ALC-002 Deterministic constraint-aware allocation with bounded optimisation
- ALC-003 Equal capacity by default with configurable relative capacity
- ALC-004 Move whole orders between packers and recalculate loads
- ALC-005 Optional product, priority and packer eligibility constraints
- ALC-006 Preserve confirmed assignments and explicitly reallocate affected work
- ALC-007 Show workload, imbalance, allocation metric and constraint conflicts
- ALC-008 Individual stations with optional teams and zones
- BAT-001 Persistent customer-hosted batches with unique identities
- BAT-002 Draft, active, completed and cancelled states
- BAT-003 Prevent the same order entering multiple active batches
- BAT-004 Detect changed, cancelled and refunded orders and flag affected assignments
- BAT-005 Resume active batches after browser or server restart
- BAT-006 Multiple non-overlapping active batches
- BAT-007 Searchable history with configurable retention and deletion
- BAT-008 Never automatically modify WooCommerce order status
- BAT-009 Preview, adjust and explicitly confirm before activation
- BAT-010 Release outstanding assignments and retain permitted audit history

Research requirement: each subsequent domain must examine current competitors, operational evidence, customer-originated problems and relevant implementation practices before recommendations; distinguish vendor claims from independent evidence. Plain-text approval, no reliance on interactive buttons.

### Picking research baseline (2026-12-31)
- https://woocommerce.com/products/picklist/ — direct competitor advertises $129/year, 100+ active installs, 13 reviews; live picking, batch picking, packing, scanning and roles. No verified sales or unmet demand.
- https://woocommerce.com/document/woo-picklist/ — separate picking and packing, quantity confirmation and batch recovery.
- https://woocommerce.com/products/pickscan/ — scan verification and tiered subscription, including free limited plan.
- https://www.shiphero.com/software-features/picking-methods — different picking methods by order mix, tote verification and location routing.
- https://www.odoo.com/documentation/master/applications/inventory_and_mrp/inventory/shipping_receiving/picking_methods/wave.html — consolidated picking and sorting handoff.

## Picking, packing and verification — provisional pending explicit approval
PCK-001–012, PAK-001–012 and VER-001–012 proposed in specification round 04. User requested continuation with no unexpected costs; this is not treated as explicit approval of every proposed requirement.

## Mandatory cost boundary (approved)
No upfront expenditure or mandatory vendor-operated infrastructure, paid APIs, recurring SDK fees, per-customer compute or remote licence checks. Use customer-hosted PHP, database, native authentication and browser capabilities. Optional customer-owned hardware must not be necessary for basic operation. Transaction fees, taxes, refunds, maintenance and support remain commercial costs to assess.

## Proposed exception, staff and data requirements (round 05)
EXC-001–010: record shortages/damage/identifier issues/cancellations/refunds/changes; block affected work only; surface unresolved exceptions; record reason/quantity/time/user; supervisor resolution; revalidate before resume; no silent substitution; no automatic refunds/inventory adjustments/cancellations; preserve unaffected work; local retained history.
STF-001–012: native WP accounts; numbered print stations; optional named assignments; administrator/supervisor/worker capabilities; assignment-scoped access; exception reporting without order edit; supervisor reassignment; optional teams/shifts; attributable actions; individual sessions on shared devices; no biometrics/surveillance/external identity; no per-seat licence charges.
DAT-001–015: local WP database; separate plugin records; native WC APIs; atomic reservations; concurrency/version checks; versioned migrations; data minimisation; retention/deletion; CSV/JSON export; preserve on deactivation/upgrade; explicit uninstall options; interrupted-operation recovery; no mandatory external services/telemetry/licence checks; bounded indexed queries; ordinary WP backup compatibility.
Research (2026-12-31): https://www.odoo.com/documentation/20.0/applications/inventory_and_mrp/inventory/warehouses_storage/inventory_management/scrap_inventory.html ; https://www.shiphero.com/security ; https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/recipe-book/ ; https://woocommerce.com/document/product-order-change-log/ . Vendor documentation, not independent buyer evidence.
