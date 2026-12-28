<?php

declare(strict_types=1);

namespace TheFrosty\WpDisableUsers\Admin;

use TheFrosty\WpDisableUsers\DisabledUsers;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use WP_User;
use function __;
use function checked;
use function current_user_can;
use function esc_attr;
use function esc_html;
use function esc_html_e;
use function is_string;
use function sanitize_text_field;
use function TheFrosty\WpUtilities\getRequest;
use function wp_nonce_field;
use function wp_unslash;
use function wp_verify_nonce;

/**
 * Class Profile
 * The "Disable this account" checkbox on somebody else's profile. Nobody can disable their own account.
 * @package TheFrosty\WpDisableUsers\Admin
 */
final class Profile extends AbstractHookProvider
{

    public const string FIELD_DISABLED = 'wp_disable_users_disabled';
    public const string FIELD_NONCE = 'wp_disable_users_nonce';
    public const string FIELD_REASON = 'wp_disable_users_reason';

    /**
     * The nonce's action.
     * @param int $user_id
     * @return string
     */
    public static function getNonceAction(int $user_id): string
    {
        return 'wp-disable-user-' . $user_id;
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        // WordPress runs these two for other people's profiles, and has others for your own.
        $this->addAction('edit_user_profile', [$this, 'render']);
        $this->addAction('edit_user_profile_update', [$this, 'save']);
    }

    /**
     * Render the fields.
     * @param WP_User $user
     */
    protected function render(WP_User $user): void
    {
        if (!current_user_can('edit_user', $user->ID)) {
            return;
        }

        $is_disabled = DisabledUsers::isDisabled($user->ID);
        $description = $is_disabled ?
            UsersTable::describe($user->ID) :
            __('It’s logged out everywhere, and can’t log in or reset its password.', 'wp-disable-users');
        ?>
        <h2><?php esc_html_e('Account access', 'wp-disable-users'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e('Disabled', 'wp-disable-users'); ?></th>
                <td>
                    <?php wp_nonce_field(self::getNonceAction($user->ID), self::FIELD_NONCE, false); ?>
                    <label>
                        <input type="checkbox" name="<?php echo esc_attr(self::FIELD_DISABLED); ?>" value="1"
                            <?php checked($is_disabled); ?>>
                        <?php esc_html_e('Disable this account', 'wp-disable-users'); ?>
                    </label>
                    <p class="description"><?php echo esc_html($description); ?></p>
                </td>
            </tr>
            <?php if (!$is_disabled) : ?>
                <tr>
                    <th scope="row">
                        <label for="<?php echo esc_attr(self::FIELD_REASON); ?>">
                            <?php esc_html_e('Reason', 'wp-disable-users'); ?>
                        </label>
                    </th>
                    <td>
                        <input type="text" class="regular-text" id="<?php echo esc_attr(self::FIELD_REASON); ?>"
                               name="<?php echo esc_attr(self::FIELD_REASON); ?>">
                        <p class="description">
                            <?php esc_html_e('Optional. Only administrators see it.', 'wp-disable-users'); ?>
                        </p>
                    </td>
                </tr>
            <?php endif; ?>
        </table>
        <?php
    }

    /**
     * Save the fields. Without our nonce the form didn't have them, so then nothing changes.
     * @param int $user_id
     */
    protected function save(int $user_id): void
    {
        $post = getRequest()->request->all();
        $nonce = $post[self::FIELD_NONCE] ?? '';
        if (
            !is_string($nonce) ||
            wp_verify_nonce($nonce, self::getNonceAction($user_id)) === false ||
            !current_user_can('edit_user', $user_id)
        ) {
            return;
        }

        if (empty($post[self::FIELD_DISABLED])) {
            DisabledUsers::enable($user_id);

            return;
        }

        $reason = $post[self::FIELD_REASON] ?? '';
        DisabledUsers::disable($user_id, is_string($reason) ? sanitize_text_field(wp_unslash($reason)) : '');
    }
}
