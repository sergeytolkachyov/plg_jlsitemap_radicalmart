<?php

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

$root = getenv('JOOMLA_ROOT');

if (!$root || !is_file($root . '/configuration.php')) {
    throw new RuntimeException('Set JOOMLA_ROOT to a Joomla test site with RadicalMart 3.x installed.');
}

// phpcs:disable PSR1.Files.SideEffects
\define('_JEXEC', 1);
\define('JPATH_BASE', realpath($root));
// phpcs:enable PSR1.Files.SideEffects
$_SERVER['HTTP_HOST']   = 'shop.example.test';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_URI'] = '/index.php';
$_SERVER['SERVER_PORT'] = '80';

require JPATH_BASE . '/includes/defines.php';
require JPATH_BASE . '/includes/framework.php';

$container = Factory::getContainer();

foreach (['session.web', 'session', Session::class, Joomla\Session\Session::class, SessionInterface::class] as $alias) {
    $container->alias($alias, 'session.web.site');
}

$app                  = $container->get(SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->setLanguageFilter(true);

// Load the working tree even if another version of the plugin is installed.
require_once \dirname(__DIR__) . '/src/Sitemap/Catalog.php';
require_once \dirname(__DIR__) . '/src/Extension/Radicalmart.php';
$app->createExtensionNamespaceMap();
