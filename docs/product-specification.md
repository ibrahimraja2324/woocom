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
