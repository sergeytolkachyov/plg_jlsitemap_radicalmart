<?php

/**
 * Displays WebTolk plugin information in the Joomla administrator form.
 *
 * @package       JLSitemap - RadicalMart
 * @subpackage    radicalmart
 * @author        WebTolk
 * @copyright     Copyright (c) 2026 WebTolk. All rights reserved.
 * @version       __DEPLOY_VERSION__
 * @since         2.0.0
 * @license       GNU General Public License version 3 or later.
 * @link          https://web-tolk.ru
 */

declare(strict_types=1);

namespace Joomla\Plugin\JLSitemap\RadicalMart\Fields;

use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\NoteField;
use Joomla\CMS\Language\Text;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Displays the installed plugin version and description in its configuration form.
 *
 * @since  2.0.0
 */
class PlugininfoField extends NoteField
{
    /**
     * The form field type.
     *
     * @var    string
     * @since  2.0.0
     */
    protected $type = 'Plugininfo';

    /**
     * Renders the plugin version and translated description.
     *
     * @return  string  The field markup, or an empty string if the plugin information is unavailable.
     *
     * @since   2.0.0
     */
    protected function getInput(): string
    {
        $app = Factory::getApplication();

        if (!$app instanceof CMSWebApplicationInterface) {
            return '';
        }

        $path = \dirname(__DIR__, 2) . '/radicalmart.xml';

        if (!is_file($path)) {
            return '';
        }

        $manifest = simplexml_load_file($path, \SimpleXMLElement::class, LIBXML_NONET);

        if ($manifest === false || !isset($manifest->version)) {
            return '';
        }

        $version     = htmlspecialchars((string) $manifest->version, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $description = Text::_('PLG_JLSITEMAP_RADICALMART_DESC');

        $app->getDocument()->getWebAssetManager()->addInlineStyle(<<<'CSS'
            @media (min-width: 1400px) {
                .plugin-info-img-svg {
                    max-width: 160px;
                }
            }
            CSS);

        return <<<HTML
            <div class="shadow p-3 p-lg-4">
                <div class="row g-3 align-items-center">
                    <div class="col-12 col-lg-4 col-xl-3 col-xxl-2">
                        <a class="d-block" href="https://web-tolk.ru" target="_blank" rel="noopener noreferrer">
                            <svg class="plugin-info-img-svg d-block w-100 h-auto" viewBox="0 0 150 50"
                                 xmlns="http://www.w3.org/2000/svg" role="img">
                                <title>WebTolk</title>
                                <g font-weight="bold" font-family="Helvetica, Arial, sans-serif" font-size="32">
                                    <text x="8.152073" y="36.085949" fill="#0fa2e6">Web</text>
                                    <text x="74.239105" y="36.081862" fill="#384148">Tolk</text>
                                </g>
                            </svg>
                        </a>
                    </div>
                    <div class="col-12 col-lg-8 col-xl-9 col-xxl-10">
                        <span class="badge bg-success text-white">v.{$version}</span>
                        {$description}
                    </div>
                </div>
            </div>
            HTML;
    }

    /**
     * Keeps the information panel free of a separate field label.
     *
     * @return  string  A single space in place of the label.
     *
     * @since   2.0.0
     */
    protected function getLabel(): string
    {
        return ' ';
    }

    /**
     * Uses the blank label as the field title.
     *
     * @return  string  The same placeholder as the field label.
     *
     * @since   2.0.0
     */
    protected function getTitle(): string
    {
        return $this->getLabel();
    }
}
