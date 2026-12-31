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

## Picking, packing and verification
Approved; individually indexed below.

## Mandatory cost boundary (approved)
No upfront expenditure or mandatory vendor-operated infrastructure, paid APIs, recurring SDK fees, per-customer compute or remote licence checks. Use customer-hosted PHP, database, native authentication and browser capabilities. Optional customer-owned hardware must not be necessary for basic operation. Transaction fees, taxes, refunds, maintenance and support remain commercial costs to assess.

## Approved exception, staff and data requirements (round 05)
EXC-001–010: record shortages/damage/identifier issues/cancellations/refunds/changes; block affected work only; surface unresolved exceptions; record reason/quantity/time/user; supervisor resolution; revalidate before resume; no silent substitution; no automatic refunds/inventory adjustments/cancellations; preserve unaffected work; local retained history.
STF-001–012: native WP accounts; numbered print stations; optional named assignments; administrator/supervisor/worker capabilities; assignment-scoped access; exception reporting without order edit; supervisor reassignment; optional teams/shifts; attributable actions; individual sessions on shared devices; no biometrics/surveillance/external identity; no per-seat licence charges.
DAT-001–015: local WP database; separate plugin records; native WC APIs; atomic reservations; concurrency/version checks; versioned migrations; data minimisation; retention/deletion; CSV/JSON export; preserve on deactivation/upgrade; explicit uninstall options; interrupted-operation recovery; no mandatory external services/telemetry/licence checks; bounded indexed queries; ordinary WP backup compatibility.
Research (2026-12-31): https://www.odoo.com/documentation/20.0/applications/inventory_and_mrp/inventory/warehouses_storage/inventory_management/scrap_inventory.html ; https://www.shiphero.com/security ; https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/recipe-book/ ; https://woocommerce.com/document/product-order-change-log/ . Vendor documentation, not independent buyer evidence.

## Final approved requirements (consolidated wording)
All 18 domains and 240 requirement identities approved in conversation on 2026-12-31. No new implementation or publication authorised by this record. Phase 1 selection pending.

### PCK
- PCK-001 — Discrete, batch and cluster picking.
- PCK-002 — Consolidated product quantities.
- PCK-003 — Trace quantities to individual orders.
- PCK-004 — Optional shelf/bin/location.
- PCK-005 — Sort by location/SKU/name.
- PCK-006 — Printable and digital lists.
- PCK-007 — Required/picked/outstanding quantities.
- PCK-008 — Corrections and undo with traceability.
- PCK-009 — Flag shortages/damage/unavailable items.
- PCK-010 — Optional tote IDs.
- PCK-011 — Separate or combined picking and packing roles.
- PCK-012 — Route optimisation only with reliable location data.

### PAK
- PAK-001 — Digital station workspace.
- PAK-002 — Product variation SKU image quantity.
- PAK-003 — Independent packed/outstanding quantities.
- PAK-004 — Printable assignments.
- PAK-005 — Order handling and packaging instructions.
- PAK-006 — Pause/resume orders.
- PAK-007 — Incomplete and blocked visibility.
- PAK-008 — Prevent completion with unconfirmed items.
- PAK-009 — Multiple parcels without splitting order ownership.
- PAK-010 — Distinguish packed ready for dispatch and shipped.
- PAK-011 — Supervisor correction and reopening.
- PAK-012 — Existing shipping and label workflows.

### VER
- VER-001 — Manual and barcode verification.
- VER-002 — Keyboard-emulating USB/Bluetooth scanners.
- VER-003 — Native identifiers SKU barcode metadata.
- VER-004 — Reject wrong products.
- VER-005 — Prevent excess quantities.
- VER-006 — Detect ambiguous identifiers.
- VER-007 — Visual and optional audible feedback.
- VER-008 — Manual fallback.
- VER-009 — Record corrections and authorised overrides.
- VER-010 — Revalidate changed items.
- VER-011 — Optional browser camera scanning.
- VER-012 — Defer weight and specialised hardware.

### OPS
- OPS-001 — Unified preparation allocation picking packing exceptions.
- OPS-002 — Central packing-floor map.
- OPS-003 — Supervisor and worker workspaces.
- OPS-004 — Responsive desktop tablet mobile.
- OPS-005 — Keyboard and scanner operation.
- OPS-006 — Large accessible controls.
- OPS-007 — Text and icons not colour alone.
- OPS-008 — Immediate actionable feedback.
- OPS-009 — Preserve unsaved work and prevent destructive navigation.
- OPS-010 — Lightweight adaptive local refresh.
- OPS-011 — Optional locally generated sounds.
- OPS-012 — Focused order workspace.
- OPS-013 — Consistent search filtering navigation.
- OPS-014 — Built-in contextual onboarding.
- OPS-015 — Independent print layouts.
- OPS-016 — Local assets no mandatory CDN or paid UI.
- OPS-017 — Translation-ready regional formatting.
- OPS-018 — Optional printed non-destructive command barcodes.

### ANA
- ANA-001 — Orders items lines processed.
- ANA-002 — Batch duration and throughput.
- ANA-003 — Assigned outstanding completed station workload.
- ANA-004 — Imbalance before and after reassignment.
- ANA-005 — Exceptions and verification errors by category.
- ANA-006 — Recurring product-level problems.
- ANA-007 — Historical period comparisons.
- ANA-008 — Distinguish active and elapsed time where measurable.
- ANA-009 — Avoid misleading employee rankings.
- ANA-010 — CSV metrics export.
- ANA-011 — Bounded indexed local analytics.
- ANA-012 — No mandatory telemetry external analytics or predictive AI.

### INT
- INT-001 — Supported WP/WC APIs.
- INT-002 — HPOS and legacy within declared range.
- INT-003 — Simple and variable physical products.
- INT-004 — Partial/full refunds and cancellations.
- INT-005 — Native custom statuses.
- INT-006 — Native identifiers and barcode metadata.
- INT-007 — Documented hooks and filters.
- INT-008 — Existing shipping and label workflows.
- INT-009 — Local CSV import/export where justified.
- INT-010 — Isolate platform-specific code.
- INT-011 — Safe activation/deactivation without WC.
- INT-012 — Only tested compatibility claims.
- INT-013 — Dedicated integrations only with justified demand.
- INT-014 — No mandatory paid dependencies external APIs or proprietary frameworks.

### SEC
- SEC-001 — Native authentication and capabilities.
- SEC-002 — Server-side permissions every protected operation.
- SEC-003 — Record-level access.
- SEC-004 — CSRF protection.
- SEC-005 — Validate and sanitise inputs.
- SEC-006 — Contextual output escaping.
- SEC-007 — Parameterised queries.
- SEC-008 — Prevent unauthorised assignment/progress edits.
- SEC-009 — Idempotent state changes.
- SEC-010 — Minimum worker information.
- SEC-011 — Exclude unnecessary PII from print.
- SEC-012 — Protect exports reports print.
- SEC-013 — Admin-only sensitive/destructive actions.
- SEC-014 — Local significant security events.
- SEC-015 — Multisite isolation where supported.
- SEC-016 — No mandatory telemetry/external customer data transmission.
- SEC-017 — Vulnerability reporting/remediation.
- SEC-018 — Compatible licensed maintained dependencies.

### QUA
- QUA-001 — Deterministic known-result tests.
- QUA-002 — Exactly once eligible assignment.
- QUA-003 — Quantity conservation.
- QUA-004 — Empty invalid incomplete large inputs.
- QUA-005 — Real WooCommerce integration.
- QUA-006 — HPOS and legacy.
- QUA-007 — Concurrent assignment and progress.
- QUA-008 — Concurrent duplicate prevention.
- QUA-009 — Interruption recovery.
- QUA-010 — Financial and inventory records unchanged.
- QUA-011 — Permission boundaries.
- QUA-012 — Active batch changes refunds cancellations.
- QUA-013 — Install upgrade deactivate uninstall.
- QUA-014 — Migration integrity and recovery.
- QUA-015 — Desktop tablet mobile workflows.
- QUA-016 — Print clipping completeness pagination.
- QUA-017 — Measured synthetic performance.
- QUA-018 — Regression tests for defects.
- QUA-019 — Free local test infrastructure.
- QUA-020 — Block critical security integrity workflow defects.

### COM
- COM-001 — One-time perpetual use and future released updates.
- COM-002 — No mandatory subscriptions usage or seat fees.
- COM-003 — No artificial order or feature limits.
- COM-004 — Prefer no-upfront/recurring-fee merchant of record.
- COM-005 — Delegate checkout transaction taxes delivery where practical.
- COM-006 — Independent installed operation.
- COM-007 — GPL-compatible licensing and redistribution rights.
- COM-008 — No proprietary DRM mandatory activation or obfuscation.
- COM-009 — One comprehensive product.
- COM-010 — Price increases for future buyers only.
- COM-011 — Synthetic self-service demo.
- COM-012 — Sales-funded agency/affiliate distribution.
- COM-013 — No paid ads before acquisition economics.
- COM-014 — No bespoke development in standard purchase.
- COM-015 — Net profitability including labour fees refunds.
- COM-016 — Demand evidence before substantial future development.
- COM-017 — Disclose compatibility limitations support refund rights.
- COM-018 — No misleading scarcity reviews or performance claims.

### DST
- DST-001 — Standard installation ZIP.
- DST-002 — Self-service installation.
- DST-003 — No mandatory vendor account for operation.
- DST-004 — Manual offline install/update packages.
- DST-005 — Optional automatic updates no dedicated infrastructure.
- DST-006 — Installed operation independent of distributor.
- DST-007 — Versioned packages and changelogs.
- DST-008 — Licence notices and attributions.
- DST-009 — Exclude credentials fixtures dev files.
- DST-010 — Test actual distributed ZIP.
- DST-011 — Compatibility and dependency diagnostics.
- DST-012 — Installation configuration recovery docs.
- DST-013 — Preserve records on updates.
- DST-014 — Backup rollback procedures.
- DST-015 — Portable release artifacts.
- DST-016 — Resolve repository visibility licensing distribution rights before publication.

### LIF
- LIF-001 — Progressive coherent releases.
- LIF-002 — Security integrity compatibility before speculation.
- LIF-003 — Supported WP WC PHP ranges.
- LIF-004 — Versioning and migration policies.
- LIF-005 — Self-service troubleshooting docs.
- LIF-006 — Local diagnostics excluding sensitive data.
- LIF-007 — General improvements from recurring problems.
- LIF-008 — No unlimited individual support commitments.
- LIF-009 — No staffing-dependent response guarantees.
- LIF-010 — Sustainable vulnerability reporting.
- LIF-011 — Demand maintenance benefit feature gates.
- LIF-012 — Reject mandatory vendor-funded infrastructure.
- LIF-013 — Preserve functionality when optional integrations end.
- LIF-014 — Deprecation and migration guidance.
- LIF-015 — Reproducible builds and archives.
- LIF-016 — Orderly discontinuation preserving installed functionality and data access subject to law.
