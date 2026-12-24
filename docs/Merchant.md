# Merchant guide

## Start with the fulfilment decision

Decide who uses an answer and what they will do with it. For example, warehouse staff need a wrapping colour before packing. The buyer may want the message repeated in an email. A telephone number seldom belongs in a list of every order. The editor treats these destinations independently.

Open **Stores → Configuration → Sales → KramKit Checkout Fields**. Choose Default Config, a website or a store view before making changes. Use **Section title** for the heading shown above questions. A blank title uses the translatable heading “Additional order details”.

- **Add field** creates an editable question. **Add starter** supplies a delivery note, purchase order number, gift message or contact phone.
- Expand a field to set its label, type, checkout step, placeholder, hint and visibility. **Required** applies while the field is visible. **Enabled** lets you retire it without deleting the configuration.
- Drag a field by its handle or use the **Move field up** and **Move field down** controls. Keep each parent above its follow-ups. **Duplicate** generates a unique code. Choose a permanent code before the first order.
- **Live preview** lets you try real controls. Open **Preview conditions** to supply sample cart facts such as country, method codes, category IDs and attribute values. Select a gift or change a choice to test follow-ups. Preview answers and files stay in the browser.
- **Import / export JSON** opens an editable copy. Copy this text before a large change. **Apply JSON** replaces the current list after confirmation. **Save Config** commits the selected scope.

The fields list inherits as one unit. To translate a form, choose a store view, clear the inheritance checkbox, keep codes and option values stable, and translate the labels, placeholders, hints and option labels. Re-enable inheritance to follow future parent changes. An overridden store keeps its own entire list.

## Choose a control

| Control | Useful for | Accepted answer |
| --- | --- | --- |
| Short text | Cost centre, reference | One string |
| Long text | Packing instructions | Multiline text |
| Email address | Additional contact | Valid email address |
| Telephone | Contact at the destination | Digits with common separators, up to 50 characters |
| Number | Quantity or measurement | Decimal with a point and optional leading minus |
| Date | Requested date | Valid calendar date in YYYY-MM-DD format |
| Dropdown | One packaging option | One configured value |
| Radio buttons | Short list of alternatives | One configured value |
| Multiple selection | Several services | Unique configured values |
| Checkbox | Gift flag, acknowledgement | Checked or omitted |
| File upload | Artwork or a short text brief | One JPG, PNG or UTF-8 TXT file up to 2 MiB |

Use a lowercase letter first in each code. The remaining characters can be lowercase letters, numbers or underscores. The limit is 48 characters. Each scope accepts up to 40 fields within 64,000 bytes of normalized configuration. Short text defaults to 255 characters and long text to 1,000. The editor accepts a limit of 1 to 2,000. Use plain text without angle brackets.

Enter one choice on each line, with the stable value to the left of a vertical bar. A list can contain up to 100 choices. For example, enter the following two lines for a wrapping colour.

```text
blue|Ocean blue
red|Red
```

A date asks for a preference. It does not reserve delivery capacity. A purchase order field records a reference without changing the payment method or price. Use Magento's checkout agreements for contractual acceptance.

## Control when a field appears

Leave a rule blank to allow any value. Conditions on different rows must all match. For a comma-separated list, any one entry can match.

| Condition | Example | Behaviour |
| --- | --- | --- |
| Countries | US, CA | Uses shipping country or the billing country for a virtual cart |
| Shipping methods | flatrate_flatrate | Matches the full carrier and method code |
| Payment methods | checkmo, banktransfer | Matches the selected payment method on the payment step |
| Customer groups | 0, 1 | Matches an exact group ID. Magento uses 0 for guests |
| Product SKUs | BOX, CARD | Matches a quote item SKU, including child lines |
| Minimum subtotal | 100.00 | Inclusive threshold in the website base currency before discounts |
| Cart type | Physical | At least one shippable item. Virtual means there are none |
| Parent field code and value | gift and 1 | Follows an earlier checkbox or choice. A multiple selection must contain the value |

A shipping field cannot depend on a payment field or payment method. Virtual carts move eligible shipping questions to payment. Use the Physical rule for questions that only make sense for a shipment. A shipping-method rule requires an actual method.

When a parent disappears, none of its descendants are submitted. The native checkout retains unsent answers in memory during step changes. A successful shipping request saves an encrypted draft. Unsent edits can be lost on reload. Changing the field definition, store or customer invalidates the previous draft.

## Combine conditions

Choose **Add condition group** and **Add condition**. Match all conditions for AND or any condition for OR. Set the outer control independently to combine groups. Existing simple restrictions must also match. Each field accepts up to 12 groups of 12 rules. Use exact product category IDs and raw, store-scoped product attribute values. For selects use option IDs. A multiselect matches any selected member. Category assignment is direct. Include child categories explicitly if needed.

Conditions apply to the whole cart, including child SKUs. Different products can satisfy different conditions in one group. For example, one item may match the category while a second item has the requested finish. The server rechecks applicable rules when the order is submitted.

## Three ready-to-use workflows

**Delivery and gifts.** The delivery and gifts example asks for instructions on physical orders. The gift checkbox reveals a required message and, on physical orders, a wrapping choice. The warehouse sees the colour on the grid. The email includes the message. The customer's order includes the selected gift details.

**Business purchases.** The business purchases example reveals a cost centre when the buyer selects business ordering. At a base subtotal of 100 or more, a physical order also shows a multiple-selection list of receiving facilities. Review the threshold for each website before saving.

**Personalization.** The personalization example combines two alternative groups. A matching category and printable attribute, or a matching SKU and minimum subtotal, can reveal a print request. The buyer then attaches artwork and chooses a finish. Replace the example IDs and codes with values from your catalog.

On Hyvä Checkout, switching a choice updates the follow-up fields after the server saves your draft. Wait for the upload confirmation before continuing. A required question must be completed on its active step.

On the optional KramKit Checkout review page, both steps appear together. Select **Update follow-up questions** after changing a parent answer. The server renders radio choices as a dropdown. Use **Update total** when changing the carrier or payment method. Native checkout updates the dependent questions automatically.

## Decide who can read each answer

| Destination | How to enable it | What to expect |
| --- | --- | --- |
| Admin order detail | Grant View checkout field answers and normal order access | All answered fields, including their codes |
| Orders grid | Select Admin order grid | The summary and up to 40 separate, filterable field columns become available in Columns after use |
| Order documents | Select Order documents | Includes the answer in invoices, shipments, credit memos and native PDFs |
| Customer and guest order views | Select Customer orders | Only the selected answers after Magento grants access |
| Transactional email | Select Order emails | Available in order, invoice, shipment and credit memo item blocks. Pre-2.0 orders retain the original confirmation-only scope |
| Integration | Grant View checkout field answers to a trusted integration | Original codes, values and display text through the restricted REST route |

New fields start with customer, email, document and grid sharing off. The grid is a searchable plain-text copy accessible to people with grid access, including applicable exports. Keep sensitive information out of that projection. Avoid collecting payment credentials, identity documents, passwords or access codes in checkout questions.

Historical orders retain the original labels, option text and sharing flags. Turning off a field stops future collection. Changing a setting does not retract a message, remove old summaries or rewrite a past order. Include custom columns and any exports in the store's retention process.

## Work with an order

Grant **View checkout field answers** and **Create and correct checkout answers** to staff who enter orders. When creating an order in Sales, choose the store and products first. Complete the questions after setting the address and payment method. Staff cannot add checkout attachments on behalf of a customer. The remaining rules still apply.

On an existing order use **Edit checkout fields** and provide a reason. The history records the administrator, time in UTC and before and after values. Reload if someone else has saved an edit. Files, retired questions and incompatible historical answers stay read-only. Editing an answer does not recalculate prices, amend an already sent message or recreate a document that was downloaded earlier.

## Receive attachments

Enable a file field only where it serves a specific operational purpose. Use uncomplicated filenames with a single extension. Maximum dimensions are 8 megapixels and 8,192 pixels on either side. Images are re-encoded and may lose metadata. Choose a simple text brief when image quality is critical. Network and PHP upload limits should allow the file and multipart overhead.

An administrator needs **Download checkout attachments**, answer access and normal order view access. The order shows the filename and a download link. File contents do not appear in analytics, the grid, documents, emails or customer views. Draft uploads expire after 24 hours. Submitted attachments follow the order record. Include encrypted files and history in backups, access reviews and deletion procedures. Never request credentials or payment card data.

## Search and measure

In **Sales → Orders**, open **Columns** and select a field with the Checkout prefix. Use its text filter to locate a value. Columns use stable codes and the latest recorded label. The 40 most recently used codes are available across stores. The original summary remains available for historical answers.

Grant **View checkout field analytics** to report users. Open **Sales → Checkout field analytics** and choose a store and inclusive UTC date range. The denominator includes every order placed in that period, including orders where a question was hidden. An order can count toward several fields. The most popular choices table includes selected dropdowns, radio buttons and checked boxes. Free text is excluded from the choices table.

## Troubleshooting and rollback

- A missing question often has a store override, a disabled parent or an unmatched method code. Test the same cart with that rule cleared in staging.
- For a checkout that stays on the loading indicator, check the browser's asset errors. Publish the correct theme and locale, including the RequireJS configuration and matching subresource integrity hashes.
- When the summary is empty, verify the per-field grid flag at the time of purchase. Allow the asynchronous sales grid job to run if enabled.
- Custom emails must render Magento's order email items block. Verify a rendered email with your active template before release.
- For a quick rollback, turn **Enable checkout fields** off at every overriding scope and refresh configuration caches. Keep the module installed for access to existing orders. Preserve database backups and Magento encryption keys before removing code or applying schema changes.
