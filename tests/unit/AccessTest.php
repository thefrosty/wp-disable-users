<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpDisableUsers;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\WpDisableUsers\Access;
use TheFrosty\WpDisableUsers\DisabledUsers;
use WP_Error;
use WP_User;
use function add_filter;
use function apply_filters;
use function get_password_reset_key;
use function get_userdata;
use function time;
use function wp_authenticate;
use function wp_generate_auth_cookie;
use function wp_is_application_passwords_available_for_user;
use const HOUR_IN_SECONDS;

/**
 * Class AccessTest
 * The plugin's own hooks, which the test suite's bootstrap adds.
 * @package TheFrosty\Tests\WpDisableUsers
 */
#[CoversClass(Access::class)]
#[UsesClass(DisabledUsers::class)]
final class AccessTest extends TestCase
{

    private WP_User $user;

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->user = get_userdata($this->createUser());
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        unset($_COOKIE[LOGGED_IN_COOKIE]);
        parent::tearDown();
    }

    /**
     * It's on every hook it needs.
     */
    public function testAddHooks(): void
    {
        $this->assertAddsHooks(new Access(), [
            'allow_password_reset',
            'authenticate',
            'determine_current_user',
            'wp_is_application_passwords_available_for_user',
        ]);
    }

    /**
     * A disabled account can't log in with its username or its email address.
     */
    public function testAuthenticate(): void
    {
        $this->assertInstanceOf(WP_User::class, wp_authenticate($this->user->user_login, self::PASSWORD));

        DisabledUsers::disable($this->user->ID);
        foreach ([$this->user->user_login, $this->user->user_email] as $login) {
            $error = wp_authenticate($login, self::PASSWORD);
            $this->assertInstanceOf(WP_Error::class, $error);
            $this->assertSame(Access::ERROR_CODE, $error->get_error_code());
        }

        DisabledUsers::enable($this->user->ID);
        $this->assertInstanceOf(WP_User::class, wp_authenticate($this->user->user_login, self::PASSWORD));
    }

    /**
     * With a wrong password, nobody finds out that the account is disabled.
     */
    public function testAuthenticateWithWrongPassword(): void
    {
        $before = wp_authenticate($this->user->user_login, 'wrong');
        DisabledUsers::disable($this->user->ID);
        $after = wp_authenticate($this->user->user_login, 'wrong');

        $this->assertInstanceOf(WP_Error::class, $before);
        $this->assertInstanceOf(WP_Error::class, $after);
        $this->assertSame($before->get_error_messages(), $after->get_error_messages());
    }

    /**
     * The message can be changed.
     */
    public function testMessage(): void
    {
        DisabledUsers::disable($this->user->ID, 'Spam');
        add_filter(
            Access::FILTER_MESSAGE,
            static fn(string $message, WP_User $user): string => "Closed: $user->user_login",
            10,
            2
        );

        $error = wp_authenticate($this->user->user_login, self::PASSWORD);
        $this->assertInstanceOf(WP_Error::class, $error);
        $this->assertSame("Closed: {$this->user->user_login}", $error->get_error_message());
    }

    /**
     * A cookie doesn't work either, even one that other code makes after the account was disabled.
     */
    public function testCookie(): void
    {
        $_COOKIE[LOGGED_IN_COOKIE] = $this->getCookie();
        $this->assertSame($this->user->ID, apply_filters('determine_current_user', false));

        DisabledUsers::disable($this->user->ID);
        $this->assertFalse(apply_filters('determine_current_user', false));

        $_COOKIE[LOGGED_IN_COOKIE] = $this->getCookie();
        $this->assertFalse(apply_filters('determine_current_user', false));
    }

    /**
     * Application passwords stop working, and none can be made.
     */
    public function testApplicationPasswords(): void
    {
        add_filter('wp_is_application_passwords_available', '__return_true');
        $this->assertTrue(wp_is_application_passwords_available_for_user($this->user));

        DisabledUsers::disable($this->user->ID);
        $this->assertFalse(wp_is_application_passwords_available_for_user($this->user));
    }

    /**
     * A new password can't be asked for.
     */
    public function testPasswordReset(): void
    {
        $this->assertIsString(get_password_reset_key($this->user));

        DisabledUsers::disable($this->user->ID);
        $this->assertInstanceOf(WP_Error::class, get_password_reset_key($this->user));
    }

    private function getCookie(): string
    {
        return wp_generate_auth_cookie($this->user->ID, time() + HOUR_IN_SECONDS, 'logged_in');
    }
}
