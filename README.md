# KramKit Checkout Fields & Order Attributes

> [Guided demo](https://kramkit.com/extensions/checkout-fields/#demo) · [Screenshots](https://kramkit.com/extensions/checkout-fields/#extension-screenshots-title) · [Installation](https://kramkit.com/extensions/checkout-fields/#installation) · [Check compatibility](https://kramkit.com/tools/compatibility/) · [Request a free assessment](https://kramkit.com/assessment/?service=install&module=checkout-fields)

## 2.0.1-rc.1 · Staging release

Checkout rejects incomplete file uploads before saving them. A single lookup retrieves attachment names for the current cart, customer and store.

Test on a staging copy before production use. Use the normal Magento deployment process and clean the affected caches.

Build checkout forms in Admin, preview conditional questions and keep the answers with each order. Merchants can request artwork, packing details and purchase references, search orders by answer, correct a value with an audit trail and show selected details on sales documents. All features are available under the MIT license.

**Version 2.0.1-rc.1** · **MIT** · **Magento 2** · **PHP 8.2 or later within the store's supported PHP range**

## Install

Use a module archive or a local Composer path repository. Install the PHP GD and Fileinfo extensions. This package requires KramKit Core 0.1.x and its dependencies. KramKit Checkout and Hyvä Checkout are optional. Checkout Fields requires no license key, registration or external subscription. Third-party checkout products and payment providers have their own terms.

For an app/code installation, install the matching Core and AiAssistant packages first. Extract this archive directly into **app/code/KramKit/CheckoutFields**. Check that registration.php is directly below that directory. Do not install a second copy under vendor.

Run the site's normal deployment procedure. On a clean staging installation, run these commands from the Magento root.

```sh
php bin/magento module:enable KramKit_AiAssistant KramKit_Core KramKit_CheckoutFields
php bin/magento setup:upgrade
php bin/magento setup:di:compile
php bin/magento setup:static-content:deploy -f en_US
php bin/magento cache:clean
```

Deploy all active store and Admin locales. Regenerate static files and integrity metadata together. Review pending schema changes before running setup on an existing site.

## Upgrade from 1.0

Back up the database, application files and Magento encryption keys. Replace the complete module, run the schema upgrade and rebuild all active themes with the commands above. The upgrade indexes previously shared answers from order snapshots. It preserves historical labels and privacy settings. Compare a known order and its grid values before reopening checkout. Existing fields start with document sharing off.

## Try a gift message

1. Open **Stores → Configuration → Sales → KramKit Checkout Fields**. Choose the target scope. The initial configuration is off with no questions.
2. In **Import / export JSON**, paste the [delivery and gifts example](examples/delivery-and-gifts.json). Select **Apply JSON** and confirm the replacement. Review the flags on each field.
3. Switch **Enable checkout fields** to Yes and save. Add a physical item and open checkout. Select **This is a gift**. Enter a greeting and select **Ocean blue**.
4. Place a test order with an offline method in staging. In **Sales → Orders**, enable **Checkout fields** in Columns. Open the order to see the saved fields.

## Guides

- [Merchant guide](docs/Merchant.md) covers controls, conditions, store scopes, recipes and troubleshooting.
- [Architecture and APIs](docs/Architecture.md) covers REST, GraphQL, validation and privacy.
- [Verification](docs/Verification.md) includes repeatable checks and integration limits.
- [Product plan](docs/Plan.md), [release notes](CHANGELOG.md) and [license](LICENSE).

The test environment used Magento Open Source 2.4.9 and PHP 8.4.18. Consult the verification guide before enabling mandatory fields on accelerated or hosted payment flows.
