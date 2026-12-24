<?php

namespace Joomla\Plugin\JLSitemap\RadicalMart\Tests;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\Plugin\JLSitemap\RadicalMart\Fields\PlugininfoField;
use PHPUnit\Framework\TestCase;

final class ManifestTest extends TestCase
{
    public function testUpdateServersAndChangelog(): void
    {
        $xml = simplexml_load_file(\dirname(__DIR__) . '/radicalmart.xml', \SimpleXMLElement::class, LIBXML_NONET);
        self::assertNotFalse($xml);

        $element = 'plg_' . $xml['group'] . '_' . $xml->files->folder[0]['plugin'];
        $servers = $xml->updateservers->server;
        self::assertCount(2, $servers);
        self::assertSame('extension', (string) $servers[0]['type']);
        self::assertSame('1', (string) $servers[0]['priority']);
        self::assertSame('https://web-tolk.ru/jupdate?element=' . $element, (string) $servers[0]);
        self::assertSame('extension', (string) $servers[1]['type']);
        self::assertSame('2', (string) $servers[1]['priority']);
        self::assertSame('https://sovmart.ru/update?element=' . $element, (string) $servers[1]);
        self::assertSame('https://web-tolk.ru/jchangelog?element=' . $element, (string) $xml->changelogurl);
    }

    public function testPluginInfoFieldRendersOwnManifest(): void
    {
        $root = \dirname(__DIR__);
        $xml  = simplexml_load_file($root . '/radicalmart.xml', \SimpleXMLElement::class, LIBXML_NONET);
        self::assertNotFalse($xml);

        $app = Factory::getApplication();

        if (!$app->getDocument()) {
            $app->loadDocument();
        }

        self::assertTrue($app->getLanguage()->load('plg_jlsitemap_radicalmart', $root, 'en-GB', true));

        $form = new Form('plg_jlsitemap_radicalmart');
        self::assertTrue($form->load('<form>' . $xml->config->fields->asXML() . '</form>'));
        $field = $form->getField('plugin_info', 'params');
        self::assertInstanceOf(PlugininfoField::class, $field);

        $input = $field->input;
        self::assertStringContainsString('v.' . $xml->version, $input);
        self::assertStringContainsString(Text::_('PLG_JLSITEMAP_RADICALMART_DESC'), $input);
        self::assertStringNotContainsString('PLG_JLSITEMAP_RADICALMART_DESC', $input);
    }

    public function testConfigurationAndTranslations(): void
    {
        $root = \dirname(__DIR__);
        $xml  = simplexml_load_file($root . '/radicalmart.xml', \SimpleXMLElement::class, LIBXML_NONET);

        self::assertNotFalse($xml);
        self::assertSame('jlsitemap', (string) $xml['group']);
        self::assertSame('upgrade', (string) $xml['method']);
        self::assertSame('WebTolk', (string) $xml->author);
        self::assertSame('radicalmart', (string) $xml->files->folder[0]['plugin']);
        self::assertFileExists($root . '/' . $xml->scriptfile);
        self::assertFalse(isset($xml->layouts));

        $fields = [];

        foreach ($xml->xpath('//field') as $field) {
            $fields[(string) $field['name']] = $field;
        }

        self::assertSame('plugininfo', (string) $fields['plugin_info']['type']);
        self::assertSame($xml->namespace . '\\Fields', (string) $fields['plugin_info']['addfieldprefix']);
        self::assertSame('unset', (string) $fields['plugin_info']['filter']);
        self::assertFileExists($root . '/src/Fields/PlugininfoField.php');

        foreach (['categories', 'products'] as $section) {
            self::assertSame('1', (string) $fields[$section . '_enable']['default']);
            self::assertSame('0.5', (string) $fields[$section . '_priority']['default']);
            self::assertSame('weekly', (string) $fields[$section . '_changefreq']['default']);
        }

        foreach (['categories_include', 'products_categories_include'] as $name) {
            self::assertSame('intarray', (string) $fields[$name]['filter']);
            self::assertSame('true', (string) $fields[$name]['multiple']);
        }

        self::assertCount(0, $fields['categories_include']->option);
        self::assertSame('JGLOBAL_ROOT', (string) $fields['products_categories_include']->option[0]);

        $strings = [];

        foreach ($xml->languages->language as $file) {
            $path = $root . '/language/' . (string) $file;
            self::assertFileExists($path);
            $keys = parse_ini_file($path, false, INI_SCANNER_RAW);
            self::assertIsArray($keys);
            $group                                  = str_ends_with($path, '.sys.ini') ? 'sys' : 'plugin';
            $strings[$group][(string) $file['tag']] = $keys;
        }

        foreach (['plugin', 'sys'] as $group) {
            self::assertEqualsCanonicalizing(
                array_keys($strings[$group]['en-GB']),
                array_keys($strings[$group]['ru-RU'])
            );
        }

        foreach (['en-GB', 'ru-RU'] as $language) {
            $description = (string) $xml->description;
            self::assertNotEmpty($strings['plugin'][$language][$description]);
            self::assertNotEmpty($strings['plugin'][$language][$xml->name . '_DESC']);
            self::assertSame($strings['sys'][$language][$description], $strings['plugin'][$language][$description]);

            foreach (['INSTALL', 'DISCOVER_INSTALL', 'UPDATE', 'UNINSTALL'] as $action) {
                self::assertNotEmpty($strings['sys'][$language][$xml->name . '_AFTER_' . $action]);
            }
        }

        $sources = [
            'plugin' => file_get_contents($root . '/src/Extension/Radicalmart.php') . $xml->config->asXML(),
            'sys'    => file_get_contents($root . '/script.php') . ' ' . $xml->name . ' ' . $xml->description,
        ];

        preg_match_all("/LANGUAGE_PREFIX \\. '(_[A-Z_]+)'/", $sources['sys'], $suffixes);

        foreach (array_diff($suffixes[1], ['_AFTER_']) as $suffix) {
            self::assertArrayHasKey($xml->name . $suffix, $strings['sys']['en-GB']);
        }

        foreach ($sources as $group => $source) {
            preg_match_all('/\bPLG_JLSITEMAP_RADICALMART[A-Z0-9_]*\b/', $source, $matches);

            foreach (array_unique($matches[0]) as $key) {
                self::assertArrayHasKey($key, $strings[$group]['en-GB']);
            }
        }
    }
}
