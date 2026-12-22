<?php

namespace Joomla\Plugin\JLSitemap\RadicalMart\Tests;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use PHPUnit\Framework\TestCase;

final class InstallerTest extends TestCase
{
    public static function actions(): array
    {
        return [['install', 1], ['update', 0], ['uninstall', 0]];
    }

    /** @dataProvider actions */
    public function testOnlyInitialInstallEnablesThisPlugin(string $action, int $writes): void
    {
        $app = $this->createMock(AdministratorApplication::class);
        $app->method('getLanguage')->willReturn(Factory::getApplication()->getLanguage());
        $app->expects(self::once())->method('enqueueMessage')
            ->with(self::stringContains('https://web-tolk.ru'), 'info');

        $db = $this->createMock(DatabaseInterface::class);
        $db->expects(self::exactly($writes))->method('updateObject')->with(
            '#__extensions',
            (object) ['type' => 'plugin', 'element' => 'radicalmart', 'folder' => 'jlsitemap', 'enabled' => 1],
            ['type', 'element', 'folder']
        )->willReturn(true);

        $container = new Container();
        $container->set(AdministratorApplication::class, $app);
        $container->set(DatabaseInterface::class, $db);
        $provider = require \dirname(__DIR__) . '/script.php';
        $provider->register($container);
        $installer = $container->get(InstallerScriptInterface::class);
        $adapter   = $this->createMock(InstallerAdapter::class);

        self::assertTrue($installer->preflight($action, $adapter));
        self::assertTrue($installer->$action($adapter));
        self::assertTrue($installer->postflight($action, $adapter));
    }
}
