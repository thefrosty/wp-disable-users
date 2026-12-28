# AGENTS.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Package Overview

WP Disable Users is a WordPress plugin that disables accounts without deleting them. It replaces the closed "Disable
Users" plugin, and uses the same user meta (`ja_disable_user`), so never rename that key.

It's only installed with Composer: there's no bundled `vendor/`, release ZIP or update checker.

## Development Commands

```bash
# Run all tests (PHP_CodeSniffer + PHPUnit)
composer tests

# Run PHP_CodeSniffer only
composer phpcs

# Run PHP Code Beautifier and Fixer only
composer phpcs:fix

# Run PHPUnit only
composer phpunit

# Run PHPUnit with HTML coverage report (90% of lines required)
composer phpunit:coverage
```

PHPUnit needs a MySQL or MariaDB database. `tests/wp-tests-config.php` reads `WORDPRESS_DB_NAME`, `WORDPRESS_DB_USER`,
`WORDPRESS_DB_PASS` and `WORDPRESS_DB_HOST`.

## Architecture Overview

- `wp-disable-users.php` - Main plugin file, bootstraps the plugin using `PluginFactory`.

| Component          | Path                       | Purpose                                                           |
|--------------------|----------------------------|-------------------------------------------------------------------|
| `Access`           | `src/Access.php`           | What a disabled account can't do: the login, cookie and password filters |
| `Admin\Profile`    | `src/Admin/Profile.php`    | The checkbox on somebody else's profile                           |
| `Admin\UsersTable` | `src/Admin/UsersTable.php` | The column, view and bulk actions on the Users page               |
| `DisabledUsers`    | `src/DisabledUsers.php`    | The static API: disable, enable, and when and why                 |

- `Access` runs last on its filters. `determine_current_user` is the one that stops cookies, including those that other
  plugins make without a password, so don't replace it with a check on `wp_login`.
- With a wrong password, a disabled account gets the same error as any other. Keep it that way.
- There's no `uninstall.php` on purpose: without the user meta, disabled accounts would work again after a reinstall.

## Coding Standards

- PHP 8.4+ with strict types
- Rules come from the shared `TheFrostyCodingStandard` ([thefrosty/coding-standard](https://github.com/thefrosty/coding-standard))
- No magic strings or numbers where a class constant exists; constants are in alphabetical order
- Don't require a package that `thefrosty/wp-utilities` already brings

## Release Process

1. Set the new version in `wp-disable-users.php`, and add it to `CHANGELOG.md`.
2. Push the version's tag, such as `1.2.3`, for a version that's on `main`. Or make the change in a branch named
   `release/1.2.3`: merging it makes the tag too.

`.github/workflows/publish.yml` then publishes the GitHub release with GitHub's notes, and updates the download on the
store when the repository has the `EDD_DOWNLOAD_ID` variable (and the `EDD_STORE_USER` and
`EDD_STORE_APPLICATION_PASSWORD` secrets). It fails when the tag isn't the version in the plugin's header. A version with
letters, such as `1.2.3-RC1`, is a pre-release, which the store doesn't get. Packagist picks up the tag; there's no ZIP.
