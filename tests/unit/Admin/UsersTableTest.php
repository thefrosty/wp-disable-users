<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpDisableUsers\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\Tests\WpDisableUsers\TestCase;
use TheFrosty\WpDisableUsers\Access;
use TheFrosty\WpDisableUsers\Admin\UsersTable;
use TheFrosty\WpDisableUsers\DisabledUsers;
use WP_User_Query;
use WPDieException;
use function apply_filters;
use function array_map;
use function get_echo;
use function preg_match;
use function set_current_screen;
use function update_user_meta;
use function wp_create_nonce;
use function wp_set_current_user;

/**
 * Class UsersTableTest
 * @package TheFrosty\Tests\WpDisableUsers\Admin
 */
#[CoversClass(UsersTable::class)]
#[UsesClass(Access::class)]
#[UsesClass(DisabledUsers::class)]
final class UsersTableTest extends TestCase
{

    private const string LOCATION = 'http://example.org/wp-admin/users.php';

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        set_current_screen('front');
        parent::tearDown();
    }

    /**
     * It's on every hook it needs.
     */
    public function testAddHooks(): void
    {
        $this->assertAddsHooks(new UsersTable(), [
            'admin_notices',
            'bulk_actions-users',
            'handle_bulk_actions-users',
            'manage_users_columns',
            'manage_users_custom_column',
            'restrict_manage_users',
            'users_list_table_query_args',
            'views_users',
        ]);
    }

    /**
     * The column says when and why, as far as that's known.
     */
    public function testColumn(): void
    {
        $this->assertArrayHasKey(UsersTable::COLUMN, apply_filters('manage_users_columns', ['name' => 'Name']));

        $user_id = $this->createUser();
        $this->assertSame('', $this->getColumn($user_id));

        update_user_meta($user_id, DisabledUsers::META_DISABLED, '1');
        $this->assertSame('Disabled', $this->getColumn($user_id));

        update_user_meta($user_id, DisabledUsers::META_DATE, 1798329600);
        $this->assertSame('Disabled on December 27, 2026', $this->getColumn($user_id));

        update_user_meta($user_id, DisabledUsers::META_REASON, 'Spam & more');
        $this->assertSame('Disabled on December 27, 2026: Spam &amp; more', $this->getColumn($user_id));

        $this->assertSame('posts', apply_filters('manage_users_custom_column', 'posts', 'another', $user_id));
    }

    /**
     * There's a view with only the disabled accounts, once there are any.
     */
    public function testView(): void
    {
        $this->assertSame([], apply_filters('views_users', []));

        $user_id = $this->createUser();
        DisabledUsers::disable($user_id);
        $views = apply_filters('views_users', []);
        $this->assertStringContainsString('(1)', $views['disabled']);
        $this->assertStringNotContainsString('current', $views['disabled']);
        $this->assertSame(['number' => 5], apply_filters('users_list_table_query_args', ['number' => 5]));

        $_GET = [UsersTable::QUERY_VIEW => 'disabled'];
        $this->assertStringContainsString('current', apply_filters('views_users', [])['disabled']);
        $query = new WP_User_Query(apply_filters('users_list_table_query_args', ['fields' => 'ID']));
        $this->assertSame([$user_id], array_map('intval', $query->get_results()));
    }

    /**
     * Bulk actions change the accounts that can be changed, and count them.
     */
    public function testBulkActions(): void
    {
        $administrator = $this->logInAsAdministrator();
        $this->assertArrayHasKey(UsersTable::ACTION_DISABLE, apply_filters('bulk_actions-users', []));
        $user_ids = [$this->createUser(), $this->createUser(), $administrator];
        $this->sendNonce();

        $location = $this->handle(UsersTable::ACTION_DISABLE, $user_ids);
        $this->assertStringContainsString(UsersTable::QUERY_CHANGED . '=2', $location);
        $this->assertTrue(DisabledUsers::isDisabled($user_ids[0]));
        $this->assertFalse(DisabledUsers::isDisabled($administrator));

        $_GET = [UsersTable::QUERY_CHANGED => '2'];
        $this->assertSame('', get_echo('do_action', ['admin_notices']));
        set_current_screen('users');
        $this->assertStringContainsString('2 accounts changed.', get_echo('do_action', ['admin_notices']));

        $location = $this->handle(UsersTable::ACTION_ENABLE, [$user_ids[0]]);
        $this->assertStringContainsString(UsersTable::QUERY_CHANGED . '=1', $location);
        $this->assertFalse(DisabledUsers::isDisabled($user_ids[0]));

        $this->assertSame(self::LOCATION, $this->handle('delete', $user_ids));
    }

    /**
     * A browser can keep to itself where it came from. WordPress has no address to go back to then.
     */
    public function testBulkActionWithoutReferrer(): void
    {
        $this->logInAsAdministrator();
        $this->sendNonce();
        $location = apply_filters(
            'handle_bulk_actions-users',
            false,
            UsersTable::ACTION_DISABLE,
            [$this->createUser()]
        );
        $this->assertStringContainsString('users.php?' . UsersTable::QUERY_CHANGED . '=1', $location);
    }

    /**
     * Bulk actions need a nonce, and permission to edit each user.
     */
    public function testBulkActionsAreRefused(): void
    {
        $user_id = $this->createUser();
        wp_set_current_user($this->createUser(['role' => 'editor']));
        $this->assertSame([], apply_filters('bulk_actions-users', []));
        $this->assertSame('', get_echo('do_action', ['restrict_manage_users', 'top']));
        $_REQUEST[UsersTable::FIELD_NONCE] = wp_create_nonce(UsersTable::NONCE_ACTION);
        $this->handle(UsersTable::ACTION_DISABLE, [$user_id]);
        $this->assertFalse(DisabledUsers::isDisabled($user_id));

        $this->logInAsAdministrator();
        // Only WordPress' own nonce, which the Users page removes.
        $_REQUEST = ['_wpnonce' => wp_create_nonce('bulk-users')];
        $this->expectException(WPDieException::class);
        $this->handle(UsersTable::ACTION_DISABLE, [$user_id]);
    }

    /**
     * Take the nonce from the form, and send it like a browser does.
     */
    private function sendNonce(): void
    {
        $this->assertSame('', get_echo('do_action', ['restrict_manage_users', 'bottom']));
        $form = get_echo('do_action', ['restrict_manage_users', 'top']);
        $this->assertSame(
            1,
            preg_match('/name="' . UsersTable::FIELD_NONCE . '" value="(\w+)"/', $form, $matches),
            $form
        );
        $_REQUEST[UsersTable::FIELD_NONCE] = $matches[1];
    }

    private function getColumn(int $user_id): string
    {
        return apply_filters('manage_users_custom_column', '', UsersTable::COLUMN, $user_id);
    }

    /**
     * @param string $action
     * @param int[] $user_ids
     * @return string
     */
    private function handle(string $action, array $user_ids): string
    {
        return apply_filters('handle_bulk_actions-users', self::LOCATION, $action, $user_ids);
    }
}
