# WP Disable Users

[![PHP from Packagist](https://img.shields.io/packagist/php-v/thefrosty/wp-disable-users.svg)]()
[![Latest Stable Version](https://img.shields.io/packagist/v/thefrosty/wp-disable-users.svg)](https://packagist.org/packages/thefrosty/wp-disable-users)
[![Total Downloads](https://img.shields.io/packagist/dt/thefrosty/wp-disable-users.svg)](https://packagist.org/packages/thefrosty/wp-disable-users)
[![License](https://img.shields.io/packagist/l/thefrosty/wp-disable-users.svg)](https://packagist.org/packages/thefrosty/wp-disable-users)
![Build Status](https://github.com/thefrosty/wp-disable-users/actions/workflows/main.yml/badge.svg)

Disables WordPress accounts without deleting them, or their content. It replaces the "Disable Users" plugin, which
WordPress.org closed in September 2026.

A disabled account:

- can't log in, with a password or in another way, such as a login link
- is logged out everywhere, right away
- can't use its application passwords, or make new ones
- can't ask for a new password

![The Users page, with two disabled accounts](.github/users.png?raw=true "Users")

## Requirements

- PHP 8.4+
- WordPress 7.0+

## Installation

It's only installed with [Composer](https://getcomposer.org/), on a site that loads Composer's autoloader:

```shell
composer require thefrosty/wp-disable-users
```

### From "Disable Users"

Both plugins mark an account in the same way (the user meta `ja_disable_user`), so accounts that are disabled stay
disabled. Activate this plugin, then delete the old one. For those accounts, it isn't known when they were disabled.

## Usage

- **On a profile** (Users → Edit), check "Disable this account". The reason is optional, and only administrators see it.
- **On the Users page**, use the bulk actions "Disable" and "Enable". The "Access" column says when and why an account was
  disabled, and the "Disabled" view lists them.

Nobody can disable their own account.

### In code

```php
use TheFrosty\WpDisableUsers\DisabledUsers;

DisabledUsers::disable($user_id, 'Spam');
DisabledUsers::isDisabled($user_id); // true
DisabledUsers::getDate($user_id);    // A Unix timestamp, or 0 when it isn't known.
DisabledUsers::getReason($user_id);  // "Spam"
DisabledUsers::enable($user_id);
```

| Hook                                    | When                                                                                           |
|-----------------------------------------|------------------------------------------------------------------------------------------------|
| `wp_disable_users_disabled` (action)    | After an account is disabled. Gets the user ID and the reason.                                 |
| `wp_disable_users_enabled` (action)     | After an account is enabled again. Gets the user ID.                                           |
| `wp_disable_users_can_disable` (filter) | Whether an account can be disabled. Gets `true` and the user ID; return `false` to protect it. |
| `wp_disable_users_message` (filter)     | What somebody sees when they log in to a disabled account. Can have HTML.                      |

Only someone with the right password sees that message, so it doesn't tell strangers which accounts exist.

## Credits

Based on the idea of [Disable Users](https://wordpress.org/plugins/disable-users/) by Jared Atchison. Licensed under
GPL-2.0-or-later.
