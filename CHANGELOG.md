# Changelog

## 1.0.1

- Fixed: the bulk actions "Disable" and "Enable" on the Users page ended with "The link you followed has expired."
- Added the `wp_disable_users_can_disable` filter, to protect accounts that always have to work.

## 1.0.0

- Initial release. It replaces Jared Atchison's Disable Users 1.0.5, and also ends sessions and blocks login links,
  application passwords and password resets.
