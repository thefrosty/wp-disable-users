<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpDisableUsers;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\WpDisableUsers\Access;
use TheFrosty\WpDisableUsers\DisabledUsers;
use WP_Session_Tokens;
use function add_action;
use function add_filter;
use function get_user_meta;
use function time;
use function update_user_meta;
use function wp_set_current_user;
use const HOUR_IN_SECONDS;

/**
 * Class DisabledUsersTest
 * @package TheFrosty\Tests\WpDisableUsers
 */
#[CoversClass(DisabledUsers::class)]
#[UsesClass(Access::class)]
final class DisabledUsersTest extends TestCase
{

    /**
     * An account is disabled once, with a date and a reason.
     */
    public function testDisable(): void
    {
        $user_id = $this->createUser();
        $calls = [];
        add_action(DisabledUsers::ACTION_DISABLED, static function (int $id, string $reason) use (&$calls): void {
            $calls[] = [$id, $reason];
        }, 10, 2);

        $this->assertFalse(DisabledUsers::isDisabled($user_id));
        $this->assertSame(0, DisabledUsers::getDate($user_id));
        $this->assertSame('', DisabledUsers::getReason($user_id));

        $this->assertTrue(DisabledUsers::disable($user_id, 'Spam'));
        $this->assertTrue(DisabledUsers::isDisabled($user_id));
        $this->assertEqualsWithDelta(time(), DisabledUsers::getDate($user_id), 5);
        $this->assertSame('Spam', DisabledUsers::getReason($user_id));

        $this->assertFalse(DisabledUsers::disable($user_id, 'Something else'));
        $this->assertSame('Spam', DisabledUsers::getReason($user_id));
        $this->assertSame([[$user_id, 'Spam']], $calls);
    }

    /**
     * Other code can protect an account.
     */
    public function testCanDisable(): void
    {
        $protected = $this->createUser();
        $another = $this->createUser();
        add_filter(
            DisabledUsers::FILTER_CAN_DISABLE,
            static fn(bool $can_disable, int $user_id): bool => $can_disable && $user_id !== $protected,
            10,
            2
        );

        $this->assertFalse(DisabledUsers::canDisable($protected));
        $this->assertFalse(DisabledUsers::disable($protected));
        $this->assertFalse(DisabledUsers::isDisabled($protected));
        $this->assertTrue(DisabledUsers::disable($another));
    }

    /**
     * Disabling an account logs it out everywhere.
     */
    public function testDisableEndsSessions(): void
    {
        $user_id = $this->createUser();
        $sessions = WP_Session_Tokens::get_instance($user_id);
        $sessions->create(time() + HOUR_IN_SECONDS);
        $sessions->create(time() + HOUR_IN_SECONDS);
        $this->assertCount(2, $sessions->get_all());

        DisabledUsers::disable($user_id);
        $this->assertCount(0, WP_Session_Tokens::get_instance($user_id)->get_all());
    }

    /**
     * Enabling an account leaves nothing behind.
     */
    public function testEnable(): void
    {
        $user_id = $this->createUser();
        $calls = [];
        add_action(DisabledUsers::ACTION_ENABLED, static function (int $id) use (&$calls): void {
            $calls[] = $id;
        });

        $this->assertFalse(DisabledUsers::enable($user_id));
        DisabledUsers::disable($user_id, 'Spam');
        $this->assertTrue(DisabledUsers::enable($user_id));
        $this->assertFalse(DisabledUsers::isDisabled($user_id));
        $this->assertSame('', get_user_meta($user_id, DisabledUsers::META_DATE, true));
        $this->assertSame('', get_user_meta($user_id, DisabledUsers::META_REASON, true));
        $this->assertSame([$user_id], $calls);
    }

    /**
     * Nobody can disable their own account, or one that doesn't exist.
     */
    public function testCannotDisable(): void
    {
        $user_id = $this->createUser();
        wp_set_current_user($user_id);

        $this->assertFalse(DisabledUsers::disable($user_id));
        $this->assertFalse(DisabledUsers::isDisabled($user_id));
        $this->assertFalse(DisabledUsers::disable(PHP_INT_MAX));
        $this->assertFalse(DisabledUsers::isDisabled(0));
    }

    /**
     * The accounts that the Disable Users plugin disabled stay disabled. It stored "0" for the others.
     */
    public function testDisableUsersPlugin(): void
    {
        $disabled = $this->createUser();
        update_user_meta($disabled, 'ja_disable_user', 1);
        $enabled = $this->createUser();
        update_user_meta($enabled, 'ja_disable_user', 0);

        $this->assertTrue(DisabledUsers::isDisabled($disabled));
        $this->assertSame(0, DisabledUsers::getDate($disabled));
        $this->assertFalse(DisabledUsers::isDisabled($enabled));
        $this->assertTrue(DisabledUsers::enable($disabled));
    }
}
