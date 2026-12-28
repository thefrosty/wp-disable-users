<?php

declare(strict_types=1);

namespace TheFrosty\WpDisableUsers;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use WP_Error;
use WP_User;
use function __;
use function apply_filters;
use function sprintf;

/**
 * Class Access
 * Keeps disabled accounts out: they can't log in, stay logged in, use an application password or reset their password.
 * @package TheFrosty\WpDisableUsers
 */
final class Access extends AbstractHookProvider
{

    public const string ERROR_CODE = 'user_disabled';
    public const string FILTER_MESSAGE = 'wp_disable_users_message';

    /** After everything else that decides who somebody is. */
    private const int PRIORITY = PHP_INT_MAX;

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addFilter('allow_password_reset', [$this, 'allowPasswordReset'], self::PRIORITY, 2);
        $this->addFilter('authenticate', [$this, 'authenticate'], self::PRIORITY);
        $this->addFilter('determine_current_user', [$this, 'determineCurrentUser'], self::PRIORITY);
        $this->addFilter(
            'wp_is_application_passwords_available_for_user',
            [$this, 'allowApplicationPasswords'],
            self::PRIORITY,
            2
        );
    }

    /**
     * Refuse a login. Only someone with the right password sees that the account is disabled: with a wrong one,
     * WordPress has already answered with its own error.
     * @param mixed $user A WP_User when the login is right.
     * @return mixed
     */
    protected function authenticate(mixed $user): mixed
    {
        if (!$user instanceof WP_User || !DisabledUsers::isDisabled($user->ID)) {
            return $user;
        }

        /**
         * Filters what somebody sees when they log in to a disabled account. It can have HTML.
         * @param string $message
         * @param WP_User $user
         */
        $message = apply_filters(
            self::FILTER_MESSAGE,
            sprintf(
                /* translators: 1: opening strong tag, 2: closing strong tag. */
                __('%1$sError:%2$s This account is disabled.', 'wp-disable-users'),
                '<strong>',
                '</strong>'
            ),
            $user
        );

        return new WP_Error(self::ERROR_CODE, (string)$message);
    }

    /**
     * Treat a disabled account as nobody, however it got in: with a cookie from before, one that other code made
     * without asking for a password (such as a login link), or an application password.
     * @param mixed $user_id
     * @return mixed
     */
    protected function determineCurrentUser(mixed $user_id): mixed
    {
        return DisabledUsers::isDisabled((int)$user_id) ? false : $user_id;
    }

    /**
     * @param mixed $allow
     * @param mixed $user A WP_User.
     * @return bool
     */
    protected function allowApplicationPasswords(mixed $allow, mixed $user): bool
    {
        return (bool)$allow && !($user instanceof WP_User && DisabledUsers::isDisabled($user->ID));
    }

    /**
     * @param mixed $allow True, false or a WP_Error.
     * @param mixed $user_id
     * @return mixed
     */
    protected function allowPasswordReset(mixed $allow, mixed $user_id): mixed
    {
        return DisabledUsers::isDisabled((int)$user_id) ? false : $allow;
    }
}
