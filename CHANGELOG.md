# Changelog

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
