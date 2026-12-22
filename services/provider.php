<?php

/**
 * @package   JLSitemap - RadicalMart
 * @version   __DEPLOY_VERSION__
 * @author    WebTolk
 * @copyright Copyright (c) 2023 Fictionlabs. All rights reserved.
 * @license   GNU/GPL license: http://www.gnu.org/copyleft/gpl.html
 * @link      https://web-tolk.ru
 */

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Plugin\JLSitemap\RadicalMart\Extension\Radicalmart;

\defined('_JEXEC') or die;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            static function (Container $container): PluginInterface {
                $config = (array) PluginHelper::getPlugin('jlsitemap', 'radicalmart');

                // Joomla 5.2 and 5.3 require the dispatcher. From 5.4 the constructor takes only the configuration.
                if (version_compare(JVERSION, '5.4', '>=')) {
                    $plugin = new Radicalmart($config);
                } else {
                    $dispatcher = $container->get(DispatcherInterface::class);
                    $plugin     = new Radicalmart($dispatcher, $config);
                }

                $plugin->setApplication(Factory::getApplication());
                $plugin->setDatabase($container->get(DatabaseInterface::class));

                return $plugin;
            }
        );
    }
};
