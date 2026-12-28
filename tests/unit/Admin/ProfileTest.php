<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpDisableUsers\Admin;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use TheFrosty\Tests\WpDisableUsers\TestCase;
use TheFrosty\WpDisableUsers\Access;
use TheFrosty\WpDisableUsers\Admin\Profile;
use TheFrosty\WpDisableUsers\Admin\UsersTable;
use TheFrosty\WpDisableUsers\DisabledUsers;
use function do_action;
use function get_echo;
use function get_userdata;
use function wp_create_nonce;
use function wp_set_current_user;

/**
 * Class ProfileTest
 * @package TheFrosty\Tests\WpDisableUsers\Admin
 */
#[CoversClass(Profile::class)]
#[UsesClass(Access::class)]
#[UsesClass(DisabledUsers::class)]
#[UsesClass(UsersTable::class)]
final class ProfileTest extends TestCase
{

    /**
     * It's on every hook it needs.
     */
    public function testAddHooks(): void
    {
        $this->assertAddsHooks(new Profile(), [
            'edit_user_profile',
            'edit_user_profile_update',
        ]);
    }

    /**
     * The field says whether the account is disabled, and why.
     */
    public function testRender(): void
    {
        $this->logInAsAdministrator();
        $user = get_userdata($this->createUser());

        $html = get_echo('do_action', ['edit_user_profile', $user]);
        $this->assertStringContainsString('name="' . Profile::FIELD_DISABLED . '"', $html);
        $this->assertStringContainsString('name="' . Profile::FIELD_REASON . '"', $html);
        $this->assertStringNotContainsString('checked', $html);

        DisabledUsers::disable($user->ID, '<b>Spam</b>');
        $html = get_echo('do_action', ['edit_user_profile', $user]);
        $this->assertStringContainsString('checked', $html);
        $this->assertStringContainsString('&lt;b&gt;Spam&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('name="' . Profile::FIELD_REASON . '"', $html);
    }

    /**
     * Only someone who can edit the user sees it.
     */
    public function testRenderWithoutPermission(): void
    {
        wp_set_current_user($this->createUser(['role' => 'editor']));

        $this->assertSame('', get_echo('do_action', ['edit_user_profile', get_userdata($this->createUser())]));
    }

    /**
     * Save the form, both ways.
     */
    public function testSave(): void
    {
        $this->logInAsAdministrator();
        $user_id = $this->createUser();

        $this->save($user_id, [Profile::FIELD_DISABLED => '1', Profile::FIELD_REASON => ' It\\\'s <i>spam</i> ']);
        $this->assertTrue(DisabledUsers::isDisabled($user_id));
        $this->assertSame('It\'s spam', DisabledUsers::getReason($user_id));

        $this->save($user_id, []);
        $this->assertFalse(DisabledUsers::isDisabled($user_id));
    }

    /**
     * Nothing changes without a valid nonce, or without permission.
     */
    public function testSaveIsRefused(): void
    {
        $this->logInAsAdministrator();
        $user_id = $this->createUser();
        $other_id = $this->createUser();

        foreach (['', 'wrong', wp_create_nonce(Profile::getNonceAction($other_id))] as $nonce) {
            $this->save($user_id, [Profile::FIELD_DISABLED => '1', Profile::FIELD_NONCE => $nonce]);
            $this->assertFalse(DisabledUsers::isDisabled($user_id));
        }

        wp_set_current_user($this->createUser(['role' => 'editor']));
        $this->save($user_id, [Profile::FIELD_DISABLED => '1']);
        $this->assertFalse(DisabledUsers::isDisabled($user_id));
    }

    /**
     * @param int $user_id
     * @param array<string, string> $fields
     */
    private function save(int $user_id, array $fields): void
    {
        $_POST = $fields + [Profile::FIELD_NONCE => wp_create_nonce(Profile::getNonceAction($user_id))];
        do_action('edit_user_profile_update', $user_id);
    }
}
