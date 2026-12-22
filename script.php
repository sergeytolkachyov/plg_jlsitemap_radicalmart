<?php

/**
 * @package       JLSitemap - RadicalMart
 * @version       __DEPLOY_VERSION__
 * @author        WebTolk
 * @copyright     Copyright (c) 2026 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 * @link          https://web-tolk.ru
 * @since         2.0.0
 */

declare(strict_types=1);

\defined('_JEXEC') or die;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Version;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            InstallerScriptInterface::class,
            new class ($container->get(AdministratorApplication::class), $container->get(DatabaseInterface::class)) implements InstallerScriptInterface {
                private const LANGUAGE_PREFIX = 'PLG_JLSITEMAP_RADICALMART';

                private readonly AdministratorApplication $app;
                private readonly DatabaseInterface $db;
                private string $minimumJoomla = '5.2.0';
                private string $minimumPhp    = '8.1';

                public function __construct(AdministratorApplication $app, DatabaseInterface $db)
                {
                    $this->app = $app;
                    $this->db  = $db;
                }

                public function install(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function uninstall(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function update(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function preflight(string $type, InstallerAdapter $adapter): bool
                {
                    return $type === 'uninstall' || $this->checkCompatible();
                }

                public function postflight(string $type, InstallerAdapter $adapter): bool
                {
                    if ($type === 'install') {
                        $this->enablePlugin();
                    }

                    $smile  = '';
                    $footer = '';

                    if ($type !== 'uninstall') {
                        $smiles = ['&#9786;', '&#128512;', '&#128521;', '&#128525;', '&#128526;', '&#128522;', '&#128591;'];
                        $smile  = $smiles[array_rand($smiles)];

                        $footerKey = self::LANGUAGE_PREFIX . '_FOOTER';
                        $language  = $this->app->getLanguage();
                        $footer    = $language->hasKey($footerKey) ? Text::_($footerKey) : '';
                    }

                    $typeUpper = strtoupper($type);
                    $html      = '
					<div class="row m-0">
						<div class="col-12 col-md-8 p-0 pe-2">
							<h2>' . $smile . ' ' . Text::_(self::LANGUAGE_PREFIX . '_AFTER_' . $typeUpper) . ' <br/>' . Text::_(self::LANGUAGE_PREFIX) . '</h2>
							' . Text::_(self::LANGUAGE_PREFIX . '_XML_DESCRIPTION') . '
							' . Text::_(self::LANGUAGE_PREFIX . '_WHATS_NEW') . '
							' . $footer . '
						</div>
						<div class="col-12 col-md-4 p-0 d-flex flex-column justify-content-start">
							<img width="180" src="https://web-tolk.ru/web_tolk_logo_wide.png" alt="WebTolk">
							<p>Joomla Extensions</p>
							<p class="btn-group">
								<a class="btn btn-sm btn-outline-primary" href="https://web-tolk.ru" target="_blank" rel="noopener noreferrer">https://web-tolk.ru</a>
								<a class="btn btn-sm btn-outline-primary" href="mailto:info@web-tolk.ru"><i class="icon-envelope"></i> info@web-tolk.ru</a>
							</p>
							<div class="btn-group-vertical mb-3 web-tolk-btn-links" role="group" aria-label="WebTolk community links">
								<a class="btn btn-danger text-white w-100" href="https://t.me/joomlaru" target="_blank" rel="noopener noreferrer">' . Text::_(self::LANGUAGE_PREFIX . '_JOOMLARU_TELEGRAM_CHAT') . '</a>
								<a class="btn btn-primary text-white w-100" href="https://t.me/webtolkru" target="_blank" rel="noopener noreferrer">' . Text::_(self::LANGUAGE_PREFIX . '_WEBTOLK_TELEGRAM_CHANNEL') . '</a>
								<a class="btn btn-success text-white w-100" href="https://max.ru/join/LChBfwGDmArJpK6--oS0qVAJA1WdRk0OPXciwryF4ZY" target="_blank" rel="noopener noreferrer">' . Text::_(self::LANGUAGE_PREFIX . '_MAX_CHANNEL') . '</a>
							</div>
							' . Text::_(self::LANGUAGE_PREFIX . '_MAYBE_INTERESTING') . '
						</div>
					</div>';

                    $this->app->enqueueMessage($html, 'info');

                    return true;
                }

                private function checkCompatible(): bool
                {
                    if (!(new Version())->isCompatible($this->minimumJoomla)) {
                        $this->app->enqueueMessage(
                            Text::sprintf(self::LANGUAGE_PREFIX . '_ERROR_COMPATIBLE_JOOMLA', $this->minimumJoomla),
                            'error'
                        );

                        return false;
                    }

                    if (!(version_compare(PHP_VERSION, $this->minimumPhp) >= 0)) {
                        $this->app->enqueueMessage(
                            Text::sprintf(self::LANGUAGE_PREFIX . '_ERROR_COMPATIBLE_PHP', $this->minimumPhp),
                            'error'
                        );

                        return false;
                    }

                    $path     = JPATH_ADMINISTRATOR . '/components/com_radicalmart/radicalmart.xml';
                    $manifest = is_file($path) ? simplexml_load_file($path) : false;

                    if (!$manifest || version_compare((string) $manifest->version, '3.0.0', '<')) {
                        $this->app->enqueueMessage(Text::_(self::LANGUAGE_PREFIX . '_ERROR_COMPATIBLE_RADICALMART'), 'error');

                        return false;
                    }

                    return true;
                }

                private function enablePlugin(): void
                {
                    $plugin          = new stdClass();
                    $plugin->type    = 'plugin';
                    $plugin->element = 'radicalmart';
                    $plugin->folder  = 'jlsitemap';
                    $plugin->enabled = 1;

                    $this->db->updateObject('#__extensions', $plugin, ['type', 'element', 'folder']);
                }
            }
        );
    }
};
