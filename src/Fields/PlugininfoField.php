<?php

/**
 * Displays WebTolk plugin information in the Joomla administrator form.
 * @package       JLSitemap - RadicalMart
 * @subpackage    radicalmart
 * @author        WebTolk
 * @copyright     Copyright (c) 2026 WebTolk. All rights reserved.
 * @version       __DEPLOY_VERSION__
 * @since         2.0.0
 * @license       GNU General Public License version 3 or later.
 * @link          https://web-tolk.ru
 */

namespace Joomla\Plugin\JLSitemap\RadicalMart\Fields;

use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\NoteField;
use Joomla\CMS\Language\Text;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class PlugininfoField extends NoteField
{
    protected $type = 'Plugininfo';

    /**
     * Render the plugin version and translated description.
     *
     * @return  string  The field input markup.
     *
     * @since   2.0.0
     */
    protected function getInput()
    {
        $app = Factory::getApplication();

        if (!$app instanceof CMSWebApplicationInterface) {
            return '';
        }

        $data    = $this->form->getData();
        $element = $data->get('element');
        $folder  = $data->get('folder');
        $path    = JPATH_PLUGINS . '/' . $folder . '/' . $element . '/' . $element . '.xml';

        if (!is_file($path) || !($wt_plugin_info = simplexml_load_file($path, \SimpleXMLElement::class, LIBXML_NONET))) {
            return '';
        }

        $wa = $app->getDocument()->getWebAssetManager();
        $wa->addInlineStyle("
			.plugin-info-img-svg:hover * {
				cursor:pointer;
			}

			@media (min-width: 1400px) {
				.plugin-info-img-svg {
					max-width: 160px;
				}
			}
		");

        return $html = '</div><div class="shadow p-3 p-lg-4">
			<div class="row g-3 align-items-center">
				<div class="col-12 col-lg-4 col-xl-3 col-xxl-2">
					<a class="d-block" href="https://web-tolk.ru" target="_blank">
						<svg class="plugin-info-img-svg d-block w-100 h-auto" viewBox="0 0 150 50" xmlns="http://www.w3.org/2000/svg">
							<g>
								<title>Go to https://web-tolk.ru</title>
								<text font-weight="bold" xml:space="preserve" text-anchor="start"
								      font-family="Helvetica, Arial, sans-serif" font-size="32" id="svg_3" y="36.085949"
								      x="8.152073" stroke-opacity="null" stroke-width="0" stroke="#000"
								      fill="#0fa2e6">Web</text>
								<text font-weight="bold" xml:space="preserve" text-anchor="start"
								      font-family="Helvetica, Arial, sans-serif" font-size="32" id="svg_4" y="36.081862"
								      x="74.239105" stroke-opacity="null" stroke-width="0" stroke="#000"
								      fill="#384148">Tolk</text>
							</g>
						</svg>
					</a>
				</div>
				<div class="col-12 col-lg-8 col-xl-9 col-xxl-10">
					<span class="badge bg-success text-white">v.' . $wt_plugin_info->version . '</span>
					' . Text::_('PLG_' . strtoupper($folder . '_' . $element) . '_DESC') . '
				</div>
			</div>
		</div><div>';
    }

    /**
     * @return  string  The field label markup.
     *
     * @since   2.0.0
     */
    protected function getLabel()
    {

        return ' ';
    }

    /**
     * Method to get the field title.
     *
     * @return  string  The field title.
     *
     * @since   2.0.0
     */
    protected function getTitle()
    {
        return $this->getLabel();
    }
}
