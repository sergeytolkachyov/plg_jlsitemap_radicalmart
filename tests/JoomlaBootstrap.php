<?php

declare(strict_types=1);

namespace Joomla\Plugin\JLSitemap\RadicalMart\Tests;

use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\DI\Container;
use Joomla\Session\SessionInterface;

/**
 * Loads the same Joomla test site for PHPUnit and the sitemap CLI command.
 *
 * @since  2.0.0
 */
final class JoomlaBootstrap
{
    /**
     * Initialises the Joomla framework with a CLI session.
     *
     * @return  Container  The test site's service container.
     *
     * @since   2.0.0
     * @throws  \RuntimeException  If the test site is unavailable or the caller is not a CLI process.
     */
    public static function boot(): Container
    {
        $root = getenv('JOOMLA_ROOT');
        $path = $root ? realpath($root) : false;

        if (PHP_SAPI !== 'cli' || !$path || !is_file($path . '/configuration.php')) {
            throw new \RuntimeException('Run in CLI with JOOMLA_ROOT pointing to a RadicalMart 3.x test site.');
        }

        \define('_JEXEC', 1);
        \define('JPATH_BASE', $path);

        require JPATH_BASE . '/includes/defines.php';
        require JPATH_BASE . '/includes/framework.php';

        $container = Factory::getContainer();

        foreach (['session', Session::class, \Joomla\Session\Session::class, SessionInterface::class] as $alias) {
            $container->alias($alias, 'session.cli');
        }

        return $container;
    }
}
