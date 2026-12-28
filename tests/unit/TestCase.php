<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpDisableUsers;

use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use function array_map;
use function array_merge;
use function has_filter;
use function remove_all_filters;
use function wp_set_current_user;

/**
 * Class TestCase
 * @package TheFrosty\Tests\WpDisableUsers
 */
class TestCase extends \WP_UnitTestCase
{

    protected const string PASSWORD = 'a password';

    /**
     * @internal Workaround to allow the tests to run on PHPUnit 10.
     * @link https://core.trac.wordpress.org/ticket/59486
     */
    public function expectDeprecated(): void
    {
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        $_GET = [];
        $_POST = [];
        $_REQUEST = [];
        wp_set_current_user(0);
        parent::tearDown();
    }

    /**
     * Fix for PHPUnit >= 11. No #[Override]: the latest WordPress test suite no longer has this method.
     */
    protected function checkRequirements(): void
    {
    }

    /**
     * Assert that a class adds something to each of its hooks, and not only the plugin's own copy of it, which the
     * bootstrap makes. WordPress' test case puts the hooks back.
     * @param AbstractHookProvider $provider
     * @param string[] $hooks
     */
    protected function assertAddsHooks(AbstractHookProvider $provider, array $hooks): void
    {
        array_map(remove_all_filters(...), $hooks);
        $provider->addHooks();
        foreach ($hooks as $hook) {
            $this->assertTrue(has_filter($hook), $hook);
        }
    }

    /**
     * Create a user.
     * @param array<string, string> $args
     * @return int
     */
    protected function createUser(array $args = []): int
    {
        return self::factory()->user->create(array_merge(['user_pass' => self::PASSWORD], $args));
    }

    /**
     * Log in as an administrator.
     * @return int
     */
    protected function logInAsAdministrator(): int
    {
        $user_id = $this->createUser(['role' => 'administrator']);
        wp_set_current_user($user_id);

        return $user_id;
    }
}
