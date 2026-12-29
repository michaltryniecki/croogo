<?php

declare(strict_types=1);

namespace Croogo\Users\Test\TestCase\Security;

use Cake\Core\Configure;
use Cake\Event\EventManager;
use Cake\Http\ServerRequest;
use Cake\ORM\TableRegistry;
use Croogo\Core\Croogo;
use Croogo\Core\TestSuite\TestCase;
use Croogo\Extensions\Event\HookableComponentEventHandler;
use Croogo\Users\Controller\Admin\UsersController;
use Croogo\Users\Model\Entity\User;

/**
 * Account actions keep their login and permission checks, and take only the fields they are for.
 */
class AnonymousAccessTest extends TestCase
{
    protected array $fixtures = [
        'plugin.Croogo/Install.AdminUsers',
        'plugin.Croogo/Install.AdminRoles',
        'plugin.Croogo/Install.AdminRolesUsers',
    ];

    /**
     * @var array<string, mixed> Configuration as it was before the test.
     */
    protected array $configBefore = [];

    protected HookableComponentEventHandler $componentLoader;

    /**
     * The components PluginManager::croogoBootstrap() hooks in an application, and the listener
     * that loads them; the test bootstrap sets up neither.
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->configBefore = [
            'Hook' => Configure::read('Hook'),
            'Acl.classname' => Configure::read('Acl.classname'),
            'App.encoding' => Configure::read('App.encoding'),
        ];
        Configure::write('Acl.classname', 'DbAcl');
        // Other tests of the suite leave App without it, and Response needs a charset.
        Configure::write('App.encoding', 'UTF-8');
        $this->componentLoader = new HookableComponentEventHandler();
        EventManager::instance()->on($this->componentLoader);
        Croogo::hookComponent('*', ['Croogo' => ['className' => 'Croogo/Core.Croogo', 'priority' => 5]]);
        foreach (['Croogo/Acl.Filter', 'Croogo/Acl.Access', 'FormProtection', 'Acl.Acl', 'Croogo/Core.Auth', 'Flash', 'Croogo/Core.Theme'] as $component) {
            Croogo::hookComponent('*', $component);
        }
    }

    /**
     * @return void
     */
    public function tearDown(): void
    {
        EventManager::instance()->off($this->componentLoader);
        Configure::write($this->configBefore);
        TableRegistry::getTableLocator()->clear();
        parent::tearDown();
    }

    /**
     * @return void
     */
    public function testResetPasswordIsNotOnTheAllowList(): void
    {
        $controller = new UsersController(new ServerRequest([
            'url' => '/admin/users/users/reset-password/1',
            'params' => [
                'prefix' => 'Admin',
                'plugin' => 'Croogo/Users',
                'controller' => 'Users',
                'action' => 'resetPassword',
                'pass' => ['1'],
            ],
        ]));
        $this->assertContains('forgot', $controller->Auth->allowedActions);

        Croogo::dispatchEvent('Croogo.beforeSetupAdminData', $controller);

        $this->assertNotContains('resetpassword', array_map('strtolower', $controller->Auth->allowedActions));
    }

    /**
     * @return void
     */
    public function testRegisterTakesOnlyTheProfileFields(): void
    {
        $users = $this->getMockForModel('Croogo/Users.Users', ['save'], [
            'className' => 'Croogo\Users\Model\Table\UsersTable',
            'table' => 'users',
            'entityClass' => User::class,
        ]);
        $users->method('save')->willReturnArgument(0);

        $user = $users->register($users->newEmptyEntity(), [
            'id' => 1,
            'status' => 1,
            'role' => ['id' => 1, 'title' => 'x'],
            'username' => 'visitor',
            'name' => 'visitor',
            'email' => 'visitor@example.test',
            'password' => 'secret-password',
            'verify_password' => 'secret-password',
        ]);

        $this->assertInstanceOf(User::class, $user);
        $this->assertSame('visitor', $user->username);
        $this->assertNull($user->id);
        $this->assertNull($user->status);
        $this->assertNull($user->role);
    }

    /**
     * @return void
     */
    public function testResetFromEmailChangesOnlyThePassword(): void
    {
        $users = TableRegistry::getTableLocator()->get('Croogo/Users.Users');
        $user = $users->get(1);
        $user->activation_key = 'key';

        $user = $users->changePasswordFromReset($user, [
            'password' => 'secret-password',
            'verify_password' => 'secret-password',
            'username' => 'other',
            'role_id' => 99,
        ]);

        $this->assertSame([], $user->getErrors());
        $this->assertTrue(password_verify('secret-password', $user->password));
        $this->assertSame('admin', $user->username);
        $this->assertSame(1, $user->role_id);
        $this->assertNull($user->activation_key);
    }
}
