# Description

This module allows you to analyze all the webapi rest done call toward your magento, and the GraphQL ones if you enable them.

# Install

`composer require ghostunicorns/module-webapi-logs`

# Configure

1. Log-in your Magento backend

2. Go to `Stores > Configuration > Advanced > Webapi Logs` and enable it. Since 1.4.0 logging is off until you do.

3. To log the requests to `/graphql` too, set `Log GraphQL Requests` to Yes (since 1.5.0). A headless storefront sends several GraphQL requests for every page it shows, so the table grows much faster.

<img src="https://github.com/ghostunicorns/module-webapi-logs/blob/main/screenshots/screen1.png" />

# Use

Go to `Reports > Webapi Logs > Show Logs`

<img src="https://github.com/ghostunicorns/module-webapi-logs/blob/main/screenshots/screen2.png" />

You can select an entry to see more details about the request and the response

<img src="https://github.com/ghostunicorns/module-webapi-logs/blob/main/screenshots/screen3.png" />

# What is stored

Every REST call, and every GraphQL request when `Log GraphQL Requests` is on, with its request url, headers and body and its response body, is written to the `webapi_logs` table and kept for the hours set in `Clean older than hours` (24 by default).

Some values are always masked before they are stored, whatever the configuration:

- headers, JSON keys, XML elements and query parameters whose name contains `password`, `token`, `secret`, `authorization`, `cookie`, `api_key`, `otp`, `nonce`, card data (`cc_number`, `cc_cid`, `card_number`, `cvv`, ...), `additional_data` or `cart_id`, case and separators ignored;
- inside a payment method (`paymentMethod` in REST, `payment_method` in GraphQL), every nested object, where payment methods put nonces and card data; the method code is kept;
- a response that is a bare JSON string, such as the token returned by `/V1/integration/admin/token` and `/V1/integration/customer/token` or a guest cart id;
- guest cart ids and password reset tokens in the request url;
- in GraphQL requests, the values the query passes to arguments and input fields with those names, as in `generateCustomerToken(email: "...", password: "...")`, the variables passed to them whatever the variable is called, and the same in the query string of a GET request. The guest cart id returned by `createEmptyCart` and `createGuestCart` is masked too.

With `Enable Secret Mode` the requestor IP and the values of the `Secret Words` are masked too. Each stored field is cut to `Max stored size per field` (256 KB by default).

Storefront AJAX calls, the checkout for example, carry customer data and are not logged unless you set `Disable Webapi logs for AJAX calls` to No.

The logs still contain personal data such as names, addresses and order contents. Enable the module only while you need it, and delete the logs with the `Delete All Logs` button when you are done.

<img src="https://github.com/ghostunicorns/module-webapi-logs/blob/main/screenshots/screen4.png" />

# Permissions

- `Reports > Webapi Logs > All Logs`: see the grid and the detail page
- `Reports > Webapi Logs > Delete All Logs`: delete the logs
- `Stores > Settings > Configuration > Webapi Logs Section`: change the configuration

# Security

Version 1.4.0 fixes vulnerabilities present in all earlier versions. Upgrade, and read [the advisory](https://github.com/ghostunicorns/module-webapi-logs/security/advisories) for what to do after the upgrade. To report a vulnerability, see [SECURITY.md](SECURITY.md).

# Contribution

Yes, of course you can contribute sending a pull request to propose improvements and fixes.

