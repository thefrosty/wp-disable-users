<?php

declare(strict_types=1);

namespace TheFrosty\WpDisableUsers\Admin;

use TheFrosty\WpDisableUsers\DisabledUsers;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use WP_User_Query;
use function __;
use function _n;
use function add_query_arg;
use function admin_url;
use function array_filter;
use function array_map;
use function check_admin_referer;
use function count;
use function current_user_can;
use function esc_html;
use function esc_html__;
use function esc_url;
use function get_current_screen;
use function get_option;
use function is_numeric;
use function number_format_i18n;
use function sprintf;
use function TheFrosty\WpUtilities\getRequest;
use function trim;
use function wp_admin_notice;
use function wp_date;
use function wp_nonce_field;

/**
 * Class UsersTable
 * On the Users page: a column and a view with the disabled accounts, and bulk actions to disable and enable them.
 * @package TheFrosty\WpDisableUsers\Admin
 */
final class UsersTable extends AbstractHookProvider
{

    public const string ACTION_DISABLE = 'wp_disable_users_disable';
    public const string ACTION_ENABLE = 'wp_disable_users_enable';
    public const string COLUMN = 'wp_disable_users';
    public const string FIELD_NONCE = 'wp_disable_users_bulk_nonce';
    public const string NONCE_ACTION = 'wp-disable-users-bulk';

    /** Query args: how many accounts an action changed, and the view with only the disabled ones. */
    public const string QUERY_CHANGED = 'wp_disable_users_changed';
    public const string QUERY_VIEW = 'wp_disable_users_view';

    private const string VIEW_DISABLED = 'disabled';

    /**
     * When and why an account was disabled, as text.
     * @param int $user_id
     * @return string "Disabled on December 27, 2026: Spam", with the parts that are known. '' when it isn't disabled.
     */
    public static function describe(int $user_id): string
    {
        if (!DisabledUsers::isDisabled($user_id)) {
            return '';
        }

        $date = DisabledUsers::getDate($user_id);
        $text = $date === 0 ? __('Disabled', 'wp-disable-users') : sprintf(
            /* translators: %s: a date. */
            __('Disabled on %s', 'wp-disable-users'),
            (string)wp_date((string)get_option('date_format'), $date)
        );
        $reason = trim(DisabledUsers::getReason($user_id));

        return $reason === '' ? $text : "$text: $reason";
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('admin_notices', [$this, 'renderNotice']);
        $this->addFilter('bulk_actions-users', [$this, 'addBulkActions']);
        $this->addFilter('handle_bulk_actions-users', [$this, 'handleBulkAction'], 10, 3);
        $this->addFilter('manage_users_columns', [$this, 'addColumn']);
        $this->addFilter('manage_users_custom_column', [$this, 'getColumn'], 10, 3);
        $this->addAction('restrict_manage_users', [$this, 'addNonce']);
        $this->addFilter('users_list_table_query_args', [$this, 'filterQuery']);
        $this->addFilter('views_users', [$this, 'addView']);
    }

    /**
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    protected function addColumn(array $columns): array
    {
        return $columns + [self::COLUMN => esc_html__('Access', 'wp-disable-users')];
    }

    /**
     * @param mixed $output
     * @param string $column
     * @param int $user_id
     * @return mixed
     */
    protected function getColumn(mixed $output, string $column, int $user_id): mixed
    {
        return $column === self::COLUMN ? esc_html(self::describe($user_id)) : $output;
    }

    /**
     * @param array<string, string> $views
     * @return array<string, string>
     */
    protected function addView(array $views): array
    {
        $query = new WP_User_Query(['fields' => 'ID', 'number' => 1] + self::getMetaQuery());
        if ($query->get_total() === 0) {
            return $views;
        }

        $views[self::VIEW_DISABLED] = sprintf(
            '<a href="%s"%s>%s <span class="count">(%s)</span></a>',
            esc_url(add_query_arg(self::QUERY_VIEW, self::VIEW_DISABLED, admin_url('users.php'))),
            self::isDisabledView() ? ' class="current" aria-current="page"' : '',
            esc_html__('Disabled', 'wp-disable-users'),
            esc_html(number_format_i18n($query->get_total()))
        );

        return $views;
    }

    /**
     * @param array<string, mixed> $args WP_User_Query arguments.
     * @return array<string, mixed>
     */
    protected function filterQuery(array $args): array
    {
        return self::isDisabledView() ? self::getMetaQuery() + $args : $args;
    }

    /**
     * @param array<string, mixed> $actions
     * @return array<string, mixed>
     */
    protected function addBulkActions(array $actions): array
    {
        if (!current_user_can('edit_users')) {
            return $actions;
        }

        return $actions + [
            self::ACTION_DISABLE => __('Disable', 'wp-disable-users'),
            self::ACTION_ENABLE => __('Enable', 'wp-disable-users'),
        ];
    }

    /**
     * Add our nonce to the form. The Users page removes WordPress' own from the address before it runs a bulk action
     * that isn't one of WordPress'.
     * @param string $which "top" or "bottom": the form has the actions twice.
     */
    protected function addNonce(string $which): void
    {
        if ($which === 'top' && current_user_can('edit_users')) {
            wp_nonce_field(self::NONCE_ACTION, self::FIELD_NONCE, false);
        }
    }

    /**
     * Disable or enable the selected accounts.
     * @param mixed $location Where WordPress goes after. False when the browser doesn't say where it came from.
     * @param string $action
     * @param array<int, int|string> $user_ids
     * @return mixed
     */
    protected function handleBulkAction(mixed $location, string $action, array $user_ids): mixed
    {
        $change = match ($action) {
            self::ACTION_DISABLE => DisabledUsers::disable(...),
            self::ACTION_ENABLE => DisabledUsers::enable(...),
            default => null,
        };
        if ($change === null) {
            return $location;
        }

        check_admin_referer(self::NONCE_ACTION, self::FIELD_NONCE);
        $changed = array_filter(
            array_map('intval', $user_ids),
            static fn(int $user_id): bool => current_user_can('edit_user', $user_id) && $change($user_id)
        );

        return add_query_arg(self::QUERY_CHANGED, count($changed), $location ?: admin_url('users.php'));
    }

    /**
     * Say how many accounts a bulk action changed.
     */
    protected function renderNotice(): void
    {
        $count = getRequest()->query->all()[self::QUERY_CHANGED] ?? null;
        if (get_current_screen()?->id !== 'users' || !is_numeric($count)) {
            return;
        }

        $count = (int)$count;
        wp_admin_notice(
            esc_html(sprintf(
                /* translators: %s: a number. */
                _n('%s account changed.', '%s accounts changed.', $count, 'wp-disable-users'),
                number_format_i18n($count)
            )),
            ['type' => $count > 0 ? 'success' : 'info', 'dismissible' => true]
        );
    }

    /**
     * WP_User_Query arguments for the disabled accounts.
     * @return array<string, string>
     */
    private static function getMetaQuery(): array
    {
        return ['meta_key' => DisabledUsers::META_DISABLED, 'meta_value' => '1'];
    }

    private static function isDisabledView(): bool
    {
        return (getRequest()->query->all()[self::QUERY_VIEW] ?? '') === self::VIEW_DISABLED;
    }
}
