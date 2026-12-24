# Architecture and APIs

## Data flow

1. The configuration backend normalizes an ordered list at `kramkit_checkoutfields/general/fields`. Magento resolves store inheritance. The two sibling settings are `enabled` and `title`.
2. The checkout provider filters by group, SKU, base subtotal, cart type, assigned categories and product attributes. The storefront receives only eligible questions, dynamic conditions and the current cart's applicable saved values. It does not receive targeting lists or reporting flags.
3. The native checkout uses shipping and payment components, a shipping validation mixin and Magento payment request modifiers. The optional server-rendered adapter adds questions to KramKit Checkout review. Neither renderer replaces Magento core templates.
4. A shipping or payment request saves a replacement draft. When the extension attribute is absent, the existing draft remains available. Supplying an empty object clears it. The GraphQL mutation follows the same replacement semantics. Drafts allow missing required answers. Invalid active answers still fail.
5. Immediately before Magento submits a single-address storefront quote, the observer recomputes conditions and validates all visible required fields. Inactive or hidden answers are omitted. Unknown codes fail validation. The snapshot is attached to the order before persistence. A successful submission clears the quote draft.
6. Readers use the order snapshot. Option codes and human-readable labels survive configuration edits. The grid projection goes through Magento's order grid resource, including asynchronous refresh.

## REST checkout

Use Magento's regular authenticated **carts/mine** or masked **guest-carts** routes. Send an object encoded as a JSON string in the **kramkit_checkout_fields** extension attribute. Each key is a field code. Use strings for scalar values, including dates and numbers. A checked checkbox is the string **1**. Omit an unchecked box. A multiselect uses a list of strings. The maximum payload is 524,288 bytes. For attachments, use the storefront session endpoint described below before submitting a token.

The following fragment belongs inside the shipping-information payload. Include Magento's address and method properties alongside the extension attributes.

```json
{
  "addressInformation": {
    "extension_attributes": {
      "kramkit_checkout_fields": "{\"delivery_note\":\"Use the side entrance\"}"
    }
  }
}
```

The payment-information request carries the complete current form. Include the guest email and billing address when Magento requires them. Keep existing agreement and provider attributes. The example uses the acceptance field set and offline check or money order in staging.

```json
{
  "paymentMethod": {
    "method": "checkmo",
    "extension_attributes": {
      "kramkit_checkout_fields": "{\"delivery_note\":\"Use the side entrance\",\"gift\":\"1\",\"greeting\":\"Enjoy!\",\"wrap\":\"blue\",\"reference\":\"PO-27\"}"
    }
  }
}
```

The payment plugin reads the field attribute before Magento imports payment data and clears it from the copy handed to the payment method. Keep request bodies out of application logs and observability exports.

## Read an order

Grant **View checkout field answers** only to trusted roles and integrations. Use the internal order entity ID. The REST response contains all recorded fields, including private ones.

```http
GET /rest/default/V1/kramkit/checkout-fields/orders/123
Authorization: Bearer <integration-token>
```

Replace **default** with the actual store code if different. A single order row has the following shape. Multiselect answers include more than one item in **values**.

```json
{
  "code": "wrap",
  "label": "Gift wrap",
  "type": "select",
  "values": ["blue"],
  "display": "Ocean blue"
}
```

Server-side integrations can inject `KramKit\CheckoutFields\Api\OrderAnswersInterface` and call **get** with the order entity ID. Internal PHP consumers must enforce their own authorization. The REST ACL is applied at the web API boundary.

## GraphQL checkout

Use the store header and the current cart's masked ID. Magento checks ownership and checkout eligibility. For a customer cart, include the customer token. Query the form again after switching stores or changing the cart. Evaluate the dynamic conditions in the returned order. An absent condition means no restriction.

```graphql
query CheckoutQuestions($cart: String!) {
  cart(cart_id: $cart) {
    kramkit_checkout_fields {
      code label type position required hint placeholder max_length
      options { value label }
      conditions {
        countries shipping payment parent equals match
        rules { match rules { type field value values } }
      }
      file_name
      values
    }
  }
}
```

Set the guest email, addresses and applicable shipping and payment methods using the normal Magento operations. Then send the full current answer list. Each scalar uses a one-element list. Omit cleared fields. Send an empty answers list to discard the draft.

```graphql
mutation SaveQuestions($cart: String!) {
  setKramKitCheckoutFields(input: {
    cart_id: $cart
    answers: [
      {code: "delivery_note", values: ["Use the side entrance"]}
      {code: "gift", values: ["1"]}
      {code: "greeting", values: ["Enjoy!"]}
      {code: "wrap", values: ["blue"]}
      {code: "reference", values: ["PO-27"]}
    ]
  }) {
    cart { kramkit_checkout_fields { code values } }
  }
}
```

Check the response for input errors before invoking Magento's **placeOrder**. The customer query returns only answers marked for the order owner.

```graphql
query MyOrders {
  customer {
    orders {
      items { number kramkit_checkout_answers { code label display } }
    }
  }
}
```

## Conditional forms and attachment transport

The server resolves catalog and account predicates for the current quote. In GraphQL request **conditions { match rules { match rules { type field value values } } }** and **file_name** along with the ordinary field properties. Evaluate remaining conditions against the active address, methods and earlier visible answers. Legacy keys and grouped predicates are combined with AND. Each group and the outer list have their own **all** or **any** operator.

Native checkout, Hyvä Checkout and KramKit Checkout use the same storefront-session upload endpoint. POST multipart **file**, **code** and the Magento **form_key** to **kramkitfields/file/upload** on the current store origin. Supply the returned opaque **token** as the answer. A successful response also contains **name**. The token is valid only for this quote, store, customer and field. A bare cart identifier or an API token alone does not provide a browser upload session. Keep file questions optional on headless channels unless the client has a suitable session integration. Staff REST reads return a filename and an empty values list for file answers.

Hyvä Checkout uses a form-key-validated POST to **kramkitfields/hyva/fields**. It merges changes into an encrypted quote draft through Magento’s cart mutex. Required checks run during step validation and at submission. Admin entry uses its own quote-bound draft. Authorized edits lock the sales order for the transaction and check a revision before updating the snapshot, summary, search index and history together.

## Storage and operational boundaries

- **quote.kramkit_field_draft** contains encrypted normalized values bound to the quote, store, customer and field-definition revision. Abandoned drafts follow Magento's quote retention schedule.
- **sales_order.kramkit_field_answers** contains the encrypted snapshot, including the display labels and publication flags at purchase. Preserve Magento's encryption key history for reads and backup restores.
- **sales_order.kramkit_field_summary** and **sales_order_grid.kramkit_field_summary** contain only the explicitly selected plain-text projection. Choose short operational values suitable for all grid readers.
- **kramkit_field_index** stores one selected plain-text answer per order and field. The upgrade from 1.0 uses batches of 100 and never changes the encrypted source. The Orders grid filters through indexed joins. Aggregate reports query the sales database locally.
- **kramkit_checkout_field_history** stores encrypted before and after snapshots. The reason, administrator, timestamp and order ID are plain metadata. Avoid buyer data in reasons.
- **kramkit_field_file** holds encrypted filenames and contents outside the web root. The endpoint checks the form key, active cart, field eligibility, file size, filename and detected content. GD decodes and re-encodes images. Text must be UTF-8. Files are delivered as attachments with caching and content sniffing disabled. This format check is not an antivirus scan.
- Each cart can upload once per file field and replace files up to 19 times in total over 24 hours. The hourly **kramkit_fields_clean_uploads** job removes expired unclaimed data. Order deletion cascades to files, history and search records. Run Magento cron and apply appropriate request limits to the upload endpoint.
- Multishipping is outside this integration. A provider that bypasses the standard payment request or submit hooks may need its own adapter.
