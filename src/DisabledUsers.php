<?php

declare(strict_types=1);

namespace TheFrosty\WpDisableUsers;

use WP_Session_Tokens;
use function apply_filters;
use function delete_user_meta;
use function do_action;
use function get_current_user_id;
use function get_user_meta;
use function get_userdata;
use function time;
use function update_user_meta;

/**
 * Class DisabledUsers
 * Disables accounts, enables them again, and says which ones are disabled. For other code to use too.
 * What a disabled account can't do is in Access.
 * @package TheFrosty\WpDisableUsers
 */
final class DisabledUsers
{

    public const string ACTION_DISABLED = 'wp_disable_users_disabled';
    public const string ACTION_ENABLED = 'wp_disable_users_enabled';

    /** Filter: whether an account can be disabled. */
    public const string FILTER_CAN_DISABLE = 'wp_disable_users_can_disable';

    /** User meta: when the account was disabled, as a Unix timestamp. Not there for the Disable Users plugin's. */
    public const string META_DATE = 'wp_disable_users_date';

    /** User meta: "1" for a disabled account. It's the Disable Users plugin's key, so its accounts stay disabled. */
    public const string META_DISABLED = 'ja_disable_user';

    /** User meta: why the account was disabled, for administrators. */
    public const string META_REASON = 'wp_disable_users_reason';

    private const string DISABLED = '1';

    /**
     * Whether an account is disabled.
     * @param int $user_id
     * @return bool
     */
    public static function isDisabled(int $user_id): bool
    {
        return $user_id > 0 && get_user_meta($user_id, self::META_DISABLED, true) === self::DISABLED;
    }

    /**
     * Whether an account can be disabled: it exists, it isn't your own, and no other code protects it.
     * @param int $user_id
     * @return bool
     */
    public static function canDisable(int $user_id): bool
    {
        if ($user_id === get_current_user_id() || get_userdata($user_id) === false) {
            return false;
        }

        /**
         * Filters whether an account can be disabled. Return false for accounts that always have to work.
         * @param bool $can_disable
         * @param int $user_id
         */
        return (bool)apply_filters(self::FILTER_CAN_DISABLE, true, $user_id);
    }

    /**
     * Disable an account, and log it out everywhere.
     * @param int $user_id
     * @param string $reason Shown to administrators.
     * @return bool False when it can't be disabled, or already is. The date and the reason stay the same then.
     */
    public static function disable(int $user_id, string $reason = ''): bool
    {
        if (self::isDisabled($user_id) || !self::canDisable($user_id)) {
            return false;
        }

        update_user_meta($user_id, self::META_DISABLED, self::DISABLED);
        update_user_meta($user_id, self::META_DATE, time());
        update_user_meta($user_id, self::META_REASON, $reason);
        WP_Session_Tokens::get_instance($user_id)->destroy_all();

        /**
         * Fires after an account is disabled.
         * @param int $user_id
         * @param string $reason
         */
        do_action(self::ACTION_DISABLED, $user_id, $reason);

        return true;
    }

    /**
     * Enable an account again. Its password and its application passwords are still the same.
     * @param int $user_id
     * @return bool False when it isn't disabled.
     */
    public static function enable(int $user_id): bool
    {
        if (!self::isDisabled($user_id)) {
            return false;
        }

        delete_user_meta($user_id, self::META_DISABLED);
        delete_user_meta($user_id, self::META_DATE);
        delete_user_meta($user_id, self::META_REASON);

        /**
         * Fires after an account is enabled again.
         * @param int $user_id
         */
        do_action(self::ACTION_ENABLED, $user_id);

        return true;
    }

    /**
     * When an account was disabled.
     * @param int $user_id
     * @return int A Unix timestamp, or 0 when that isn't known or it isn't disabled.
     */
    public static function getDate(int $user_id): int
    {
        return self::isDisabled($user_id) ? (int)get_user_meta($user_id, self::META_DATE, true) : 0;
    }

    /**
     * Why an account was disabled.
     * @param int $user_id
     * @return string
     */
    public static function getReason(int $user_id): string
    {
        return self::isDisabled($user_id) ? (string)get_user_meta($user_id, self::META_REASON, true) : '';
    }
}
