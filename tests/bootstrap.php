<?php

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\Plugin\JLSitemap\RadicalMart\Tests\JoomlaBootstrap;

require_once __DIR__ . '/JoomlaBootstrap.php';

$_SERVER['HTTP_HOST']   = 'shop.example.test';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_URI'] = '/index.php';
$_SERVER['SERVER_PORT'] = '80';

$container = JoomlaBootstrap::boot();

// PluginHelper reads the current user from the session when the provider is resolved.
$container->alias('session.web', 'session.cli');

$app                  = $container->get(SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->setLanguageFilter(true);

// Load the working tree even if another version of the plugin is installed.
require_once \dirname(__DIR__) . '/src/Sitemap/Catalog.php';
require_once \dirname(__DIR__) . '/src/Extension/Radicalmart.php';
require_once \dirname(__DIR__) . '/src/Fields/PlugininfoField.php';
$app->createExtensionNamespaceMap();
