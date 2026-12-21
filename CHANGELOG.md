# Changelog

## 1.5.0

- GraphQL requests can be logged by setting `Log GraphQL Requests` to Yes, off by default. The values the query passes to
  sensitive arguments and input fields are masked, inline or as variables, in POST bodies and in GET urls (#4).
- Fixed "There is no active transaction" and a PHP fatal error added to the API response when the log row could not
  be written, for example because it was larger than the database's `max_allowed_packet` (#12). The row is now
  written with a single INSERT outside any transaction, and a large row is cut to fit `max_allowed_packet`.
- `Max stored size per field` is capped at 16000 KB, the size of the columns.
- `cart_id` and `cartId` are masked like the other secret keys, because the guest checkout sends the guest cart id in the
  request body too, not only in the url. Inside a payment method, nested objects are masked whole.
- `CleanCommand::execute()` declares its `int` return type, required by Symfony Console 7 (#17). Shipped in 1.3.6.

## 1.4.0

Security release: upgrade as soon as possible. Details in the GitHub security advisory of this repository.

- Fixed a stored cross-site scripting in the log detail page: "Prettify JSON" rendered the logged body as HTML.
- Fixed bearer tokens stored in clear: the response of the token endpoints, a bare JSON string, is now masked.
- Credentials, tokens, cookies, authorization headers and payment data are masked in every case, case and
  separators ignored (`newPassword`, `resetToken`, `X-Api-Key`), in JSON, XML, query strings and urls. Secret mode
  now adds the requestor IP and the configured secret words on top of them.
- The grid data endpoint now enforces the `All Logs` permission and returns only the grid columns.
- "Delete All Logs" asks for confirmation, is a POST with the form key and has its own permission, `Delete All Logs`.
  The configuration section has its own permission, `Webapi Logs Section`: grant both to the roles that need them.
- Logging is off by default, and storefront AJAX calls are excluded by default. Installations that never saved the
  configuration stop logging until an admin enables it.
- Each stored field is cut to `Max stored size per field` (256 KB by default).
- A failure while logging can no longer change the API response.
- The upgrade empties the `webapi_logs` table once, so that no row stored by an earlier version is kept.
- The detail page no longer turns the logged url into a link.
- The package name in `composer.json` is now `ghostunicorns/module-webapi-logs`, the name it has on Packagist.
