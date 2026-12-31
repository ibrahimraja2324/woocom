# Commercial gate C0 — 2026-12-31

**Decision: STOP paid-product development on the initial generic supplier-price-import thesis; do not spend today rebuilding it.**

## Direct checked substitutes
1. WooCommerce core already bulk-updates products by ID/SKU: https://woocommerce.com/document/product-csv-importer-exporter/
2. EmberPrice (free): supplier CSV/XLSX imports; automatic/manual SKU/name matching, global margin/VAT/rounding and category rules; preview, history and rollback; stale-preview blocking, interrupted-job resume. https://en-gb.wordpress.org/plugins/emberprice/ ; https://emberprice.com/
3. Pihlfelt Cost & Margin Pricing (free): supplier CSV import, margin/markup, FX, rounded prices, protected sale prices, preview and undo journal; additional paid tier. https://wordpress.org/plugins/pihlfelt-cost-margin-pricing-for-woocommerce/
4. WooCommerce Price and Stock Import: price updates with preflight listing and warning to back up: https://woocommerce.com/document/price-stock-import/

## Proposed features already addressed
| Our initial claim | Adequate existing free substitute? |
|---|---|
| Supplier CSV upload | Yes |
| SKU matching | Yes |
| Markup/margin | Yes |
| Row-level preview | Yes |
| Price guardrails | Yes |
| Rollback | Yes |
| Variable/variation products | EmberPrice documents support |
| Offline/customer hosted | Existing WP plugins are already customer-hosted |

## Customer demand
There is a real workflow, but **no two independently verified buyer-originated posts with budgets or evidence of willingness to pay specifically for a missing capability were found within this bounded inspection**. This is not proof nobody wants it. It is enough to reject paid differentiation based only on common features.

## Decision / execution instructions
**Reject** building a $29 generic clone as a commercial one-day launch. The spec remains as a falsifiable technical contract if new *independent* evidence reveals an actually missing feature. Do **not** expand this into another research initiative or build platform infrastructure. If the one-day goal is still controlling, pivot to a different narrowly scoped opportunity with at least one meaningful competing weakness and a launchable test. No code has been implemented, and no listing is published.

**Reopen trigger:** an original dated customer request or funded contract identifying a material workflow absent from EmberPrice/Pihlfelt and other accessible substitutes, with realistic 1-day delivery and reachable distribution. Do not reopen on generic interest or hypothetical revenue projections.
