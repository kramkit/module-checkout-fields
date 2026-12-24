# Checkout Fields 2.0 delivery plan

Keep all module features available under the MIT license. A store needs no subscription, remote account or analytics service to collect answers.

| Area | Acceptance criteria |
| --- | --- |
| Hyvä Checkout | Show and validate relevant answers, retain drafts across steps and enforce required answers before order placement. Keep Magento's native and KramKit checkouts independent. |
| Editor | Reorder fields by dragging or keyboard controls, preview shopper controls and conditions, then save and reopen a store override. |
| Attachments | Restrict file formats and size, re-encode images, keep the payload private, reject foreign cart tokens, expire drafts and limit downloads by role and order. |
| Admin orders | Capture answers while creating orders, allow authorized corrections, reject stale changes and preserve an encrypted history. |
| Documents | Put opted-in answers on invoices, shipments, credit memos and PDFs. Check that staff-only data stays private. |
| Rules | Combine AND and OR groups, product categories and attributes. Evaluate cart facts on the server. Test both branches and hidden mandatory answers. |
| Reporting | Give selected answers separate filterable order columns and a scoped report. Verify backfill, edits and exclusions. |
| Payments | Exercise installed payment adapters and checkout submission without disclosing field data to processors. Record the exact boundaries between local checks and external payment authorization. |

## Upgrade and verification

1. Install the 1.0 package on a disposable Magento store, create an order and keep its answers and labels for comparison.
2. Upgrade in place, run schema validation, compile dependency injection, deploy en_US assets and check the historical order.
3. Test positive and rejection paths on the storefront and in Admin, including roles, input integrity and the EU VAT order block.
4. Run PHP and JavaScript tests and check the distribution, handbook links and language. Record limitations alongside the verified scope. Public release is separate.
