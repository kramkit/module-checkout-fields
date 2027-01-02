# Release notes

## 2.0.1-rc.1

Checkout rejects incomplete file uploads before saving them. A single lookup retrieves attachment names for the current cart, customer and store.

Use the normal Magento deployment process and clean the affected caches. Verify this prerelease in staging.

## 2.0.0

- Added Hyvä Checkout support, drag and drop, keyboard ordering and a conditional preview.
- Added grouped AND and OR conditions, category and product attribute checks, and private image and text attachments.
- Added Admin order creation and corrections with encrypted history, independent role permissions and stale edit rejection.
- Added invoice, shipment and credit memo fields, PDF output and transactional email support.
- Added per-field Orders columns, filters, local analytics and a migration for 1.0 grid answers.
- Added payment adapter checks and integration coverage for checkout, document and order workflows.

## 1.0.0

- Added a scope-aware Admin editor, live preview, four starters, field ordering, duplication and JSON import and export.
- Added ten control types, conditional questions, inline feedback and server-side validation for native checkout.
- Added KramKit Checkout review support and typed GraphQL cart and customer fields.
- Added encrypted quote drafts and order snapshots with independent account, email and Orders grid visibility.
- Added restricted order reads through a Magento service contract and REST, example field sets and automated checks.
