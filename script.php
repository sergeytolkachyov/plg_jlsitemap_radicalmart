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
    /**
     * Registers the plugin installer script in the DI container.
     *
     * @param   Container  $container  The DI container.
     *
     * @return  void
     *
     * @since   2.0.0
     */
    public function register(Container $container): void
    {
        $container->set(
            InstallerScriptInterface::class,
            new class (
                $container->get(AdministratorApplication::class),
                $container->get(DatabaseInterface::class)
            ) implements InstallerScriptInterface {
                private const LANGUAGE_PREFIX = 'PLG_JLSITEMAP_RADICALMART';
                private const MINIMUM_JOOMLA  = '5.0.0';
                private const MINIMUM_PHP     = '8.1';

                /**
                 * Creates the installer script.
                 *
                 * @param   AdministratorApplication  $app  The administrator application.
                 * @param   DatabaseInterface         $db   The database connection.
                 *
                 * @since   2.0.0
                 */
                public function __construct(
                    private readonly AdministratorApplication $app,
                    private readonly DatabaseInterface $db
                ) {
                }

                /**
                 * Handles installation before the plugin is enabled in postflight.
                 *
                 * @param   InstallerAdapter  $adapter  The installer adapter.
                 *
                 * @return  boolean  True to continue the installation.
                 *
                 * @since   2.0.0
                 */
                public function install(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                /**
                 * Handles removal of the plugin.
                 *
                 * @param   InstallerAdapter  $adapter  The installer adapter.
                 *
                 * @return  boolean  True to continue the uninstallation.
                 *
                 * @since   2.0.0
                 */
                public function uninstall(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                /**
                 * Handles an update without changing the plugin's enabled state.
                 *
                 * @param   InstallerAdapter  $adapter  The installer adapter.
                 *
                 * @return  boolean  True to continue the update.
                 *
                 * @since   2.0.0
                 */
                public function update(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                /**
                 * Checks the installation requirements unless the plugin is being removed.
                 *
                 * @param   string            $type     The installation action.
                 * @param   InstallerAdapter  $adapter  The installer adapter.
                 *
                 * @return  boolean  True if the requested action can proceed.
                 *
                 * @since   2.0.0
                 */
                public function preflight(string $type, InstallerAdapter $adapter): bool
                {
                    return $type === 'uninstall' || $this->checkCompatible();
                }

                /**
                 * Enables the plugin on initial installation and displays the result of the action.
                 *
                 * @param   string            $type     The installation action.
                 * @param   InstallerAdapter  $adapter  The installer adapter.
                 *
                 * @return  boolean  True on success.
                 *
                 * @since   2.0.0
                 */
                public function postflight(string $type, InstallerAdapter $adapter): bool
                {
                    if ($type === 'install') {
                        $this->enablePlugin();
                    }

                    $this->app->enqueueMessage($this->installationMessage($type), 'info');

                    return true;
                }

                /**
                 * Renders the translated installation, update or removal message.
                 *
                 * @param   string  $type  The installation action.
                 *
                 * @return  string  The message markup.
                 *
                 * @since   2.0.0
                 */
                private function installationMessage(string $type): string
                {
                    $smile  = '';
                    $footer = '';

                    if ($type !== 'uninstall') {
                        $smiles = [
                            '&#9786;', '&#128512;', '&#128521;', '&#128525;', '&#128526;', '&#128522;', '&#128591;',
                        ];
                        $smile     = $smiles[array_rand($smiles)];
                        $footerKey = self::LANGUAGE_PREFIX . '_FOOTER';
                        $footer    = Text::_($footerKey);

                        if ($footer === $footerKey) {
                            $footer = '';
                        }
                    }

                    $heading     = Text::_(self::LANGUAGE_PREFIX . '_AFTER_' . strtoupper($type));
                    $name        = Text::_(self::LANGUAGE_PREFIX);
                    $description = Text::_(self::LANGUAGE_PREFIX . '_XML_DESCRIPTION');
                    $changes     = Text::_(self::LANGUAGE_PREFIX . '_WHATS_NEW');
                    $extensions  = Text::_(self::LANGUAGE_PREFIX . '_EXTENSIONS');
                    $community   = htmlspecialchars(Text::_(self::LANGUAGE_PREFIX . '_COMMUNITY_LINKS'), ENT_QUOTES);
                    $chat        = Text::_(self::LANGUAGE_PREFIX . '_JOOMLARU_TELEGRAM_CHAT');
                    $channel     = Text::_(self::LANGUAGE_PREFIX . '_WEBTOLK_TELEGRAM_CHANNEL');
                    $max         = Text::_(self::LANGUAGE_PREFIX . '_MAX_CHANNEL');
                    $related     = Text::_(self::LANGUAGE_PREFIX . '_MAYBE_INTERESTING');

                    return <<<HTML
                        <div class="row m-0">
                            <div class="col-12 col-md-8 p-0 pe-2">
                                <h2>{$smile} {$heading} <br>{$name}</h2>
                                {$description}
                                {$changes}
                                {$footer}
                            </div>
                            <div class="col-12 col-md-4 p-0 d-flex flex-column justify-content-start">
                                <img width="180" src="https://web-tolk.ru/web_tolk_logo_wide.png" alt="WebTolk">
                                <p>{$extensions}</p>
                                <p class="btn-group">
                                    <a class="btn btn-sm btn-outline-primary" href="https://web-tolk.ru"
                                       target="_blank" rel="noopener noreferrer">https://web-tolk.ru</a>
                                    <a class="btn btn-sm btn-outline-primary" href="mailto:info@web-tolk.ru">
                                        <i class="icon-envelope" aria-hidden="true"></i> info@web-tolk.ru
                                    </a>
                                </p>
                                <div class="btn-group-vertical mb-3 web-tolk-btn-links" role="group"
                                     aria-label="{$community}">
                                    <a class="btn btn-danger text-white w-100" href="https://t.me/joomlaru"
                                       target="_blank" rel="noopener noreferrer">{$chat}</a>
                                    <a class="btn btn-primary text-white w-100" href="https://t.me/webtolkru"
                                       target="_blank" rel="noopener noreferrer">{$channel}</a>
                                    <a class="btn btn-success text-white w-100"
                                       href="https://max.ru/join/LChBfwGDmArJpK6--oS0qVAJA1WdRk0OPXciwryF4ZY"
                                       target="_blank" rel="noopener noreferrer">{$max}</a>
                                </div>
                                {$related}
                            </div>
                        </div>
                        HTML;
                }

                /**
                 * Checks the installed versions of Joomla, PHP and RadicalMart.
                 *
                 * @return  boolean  True if all minimum requirements are met.
                 *
                 * @since   2.0.0
                 */
                private function checkCompatible(): bool
                {
                    if (!(new Version())->isCompatible(self::MINIMUM_JOOMLA)) {
                        $this->app->enqueueMessage(
                            Text::sprintf(self::LANGUAGE_PREFIX . '_ERROR_COMPATIBLE_JOOMLA', self::MINIMUM_JOOMLA),
                            'error'
                        );

                        return false;
                    }

                    if (version_compare(PHP_VERSION, self::MINIMUM_PHP, '<')) {
                        $this->app->enqueueMessage(
                            Text::sprintf(self::LANGUAGE_PREFIX . '_ERROR_COMPATIBLE_PHP', self::MINIMUM_PHP),
                            'error'
                        );

                        return false;
                    }

                    $path     = JPATH_ADMINISTRATOR . '/components/com_radicalmart/radicalmart.xml';
                    $manifest = is_file($path)
                        ? simplexml_load_file($path, SimpleXMLElement::class, LIBXML_NONET)
                        : false;

                    if ($manifest === false || version_compare((string) $manifest->version, '3.0.0', '<')) {
                        $this->app->enqueueMessage(
                            Text::_(self::LANGUAGE_PREFIX . '_ERROR_COMPATIBLE_RADICALMART'),
                            'error'
                        );

                        return false;
                    }

                    return true;
                }

                /**
                 * Enables the RadicalMart sitemap plugin in the extensions table.
                 *
                 * @return  void
                 *
                 * @since   2.0.0
                 */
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
