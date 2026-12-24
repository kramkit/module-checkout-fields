# Verification and support boundaries

## Release checks for 2.0.0

The acceptance environment used Magento Open Source 2.4.9, PHP 8.4.18, MySQL 8.4 and en_US. It had a disposable database, loopback storefronts, disabled outbound mail, offline VAT checks and check or money order payments. No funds moved.

| Area | Observed result |
| --- | --- |
| Upgrade | Installed 1.0, placed an order, upgraded to 2.0, checked schema and data patches, compiled DI and deployed Admin, Luma and Hyvä assets. The historical order retained its original encrypted answers, labels, grid summary and two searchable values. |
| Checkout | Completed browser orders on Luma, Hyvä Checkout 1.3.16 in both default and One Page modes, and KramKit Checkout 0.6.2. Checked required fields, conditional gift questions, saved answers and the order data. |
| Editor | Changed the preview, dragged a field, saved and reopened the form, then restored the original order. The nested conditions survived both saves. |
| Files | Uploaded text and PNG files through the session endpoint and placed orders. Retrieved the original text and a newly encoded image. Rejected a wrong format, oversize file, incorrect field, invalid form key, foreign cart, consumed token and expired token. Verified cleanup, download permissions, attachment headers and the absence of file tokens in the order service response. |
| Admin | Created an order after an AJAX shipping refresh. Corrected an existing order and checked actor, reason and before and after values. Verified encrypted history, stale edit rejection, immutable files and refreshed search data. |
| Documents | Rendered the new and view layouts for invoices, shipments and credit memos. Generated native PDFs from in-memory documents, extracted the text and checked the publication flags. A two-order invoice PDF kept each answer on its own page. Exercised the email item blocks without sending mail. |
| Rules | Tested grouped AND and OR expressions, category and raw attribute checks, missing parents and hidden answers. Confirmed that shopper queries did not return private catalog rules. |
| Reporting | Filtered a custom Orders column, reviewed store and date filters in the report, and checked the search index before and after a correction. |
| APIs | Placed guest and signed-in REST orders and a guest order via GraphQL. Rejected invalid options and invalid file tokens. A customer query returned only customer-visible answers. The customer token could not read the staff endpoint. A virtual-only order excluded the hidden physical delivery note. |
| EU VAT | With KramKit EU VAT 1.2.4 enabled, both sections appeared on the same order. Independent role checks and missing, malformed and incomplete VAT records passed. Registry calls were disabled. |

## Payment compatibility

The offline adapter check used Magento PayPal 101.0.9 (Express), PayPal Braintree 4.8.0 and Mollie 3.4.1 (iDEAL). It ran the real quote payment import plugin, stopped before method availability checks and invoked each installed method's data assignment. It checked mandatory validation, retry without resending answers, original totals, agreement IDs, processor-specific data, separation of private answers and the order snapshot.

The environment had no configured sandbox credentials. The adapter checks do not establish hosted redirect, 3-D Secure, wallet, webhook, authorization, capture, refund or cancellation behaviour. For each production method, use its own sandbox to complete both the successful and cancelled flows. Retry after cancellation, verify one order per purchase, compare totals and check the retained answers. Include express buttons that can bypass the normal checkout steps. Keep required fields disabled on any route that cannot collect them.

## Repeatable checks

Run these commands from a Magento root with the module in app/code. Adjust the module path for Composer installations. For a repository checkout outside Magento set **MAGENTO_ROOT** to the Magento installation before running PHPUnit. The JavaScript checks use Node without extra packages.

```sh
module=app/code/KramKit/CheckoutFields
vendor/bin/phpunit --no-configuration --do-not-cache-result --bootstrap "$module/Test/bootstrap.php" "$module/Test/Unit"
for test in "$module"/Test/Js/*.js
do
    node "$test" || exit 1
done
```

1. Use a disposable staging store with outgoing mail and live payment routes disabled. Enable flat rate shipping and check or money order. Use a salable physical product.
2. In **Import / export JSON**, paste **examples/acceptance-v2.json**. Replace category 35, attribute **kk_tone** and option 4 with values matching the test product. Select **Apply JSON**, enable checkout fields and save. This replaces the fields at the selected scope.
3. With a US destination verify the required delivery note blocks progress. Enter a note, advance and reload. Select the gift checkbox and verify a blank message prevents placement. Enter a message, choose **Ocean blue**, fill in the purchase reference and enter a short packing instruction such as **Desk 8**. Optionally attach a small PNG. Use check or money order and place the order.
4. Run the following read-only check with the numeric order entity ID from Admin. This differs from the displayed order number. Wait for the grid job if asynchronous updates are enabled.

```sh
php "$module/Test/Integration/VerifyVersionTwo.php" 123
```

5. Repeat with a product outside the category. The packing field should disappear at a US address. For the alternative branch, use France with check or money order. Check that changing payment hides the question again.
6. Open the order, correct the packing instruction with a reason and verify the old and new answers. Reload the grid and run the check again. Test access with an account that lacks attachment download permission.
7. For the original five-field regression, use **examples/acceptance.json** and follow the same US checkout without packing or an attachment. Run **php "$module/Test/Integration/VerifyOrder.php" 123** with this order's entity ID.
8. With all three payment packages installed, enable either acceptance fixture at the default scope. Run **php "$module/Test/Integration/VerifyPaymentCompatibility.php"** to repeat the offline adapter checks.

## Other limits

The supported order flow is single-address checkout. Admin staff cannot upload on behalf of buyers. Browser-session uploads require a storefront session even when a headless client submits the resulting token. The file checks cover format and re-encoding. They do not scan for malware. Custom themes, document renderers, other Magento and PHP versions and extensions that replace the checkout pipeline require their own acceptance tests.
