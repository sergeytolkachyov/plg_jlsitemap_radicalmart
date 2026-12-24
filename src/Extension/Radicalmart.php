<?php

/**
 * @package   JLSitemap - RadicalMart
 * @version   __DEPLOY_VERSION__
 * @author    WebTolk
 * @copyright Copyright (c) 2023 Fictionlabs. All rights reserved.
 * @license   GNU/GPL license: http://www.gnu.org/copyleft/gpl.html
 * @link      https://web-tolk.ru
 */

declare(strict_types=1);

namespace Joomla\Plugin\JLSitemap\RadicalMart\Extension;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\RadicalMart\Site\Helper\RouteHelper;
use Joomla\Component\RadicalMart\Site\Mapping\CategoryMapping;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;
use Joomla\Plugin\JLSitemap\RadicalMart\Sitemap\Catalog;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Adds RadicalMart categories and products to JL Sitemap.
 *
 * @since  0.0.1
 */
final class Radicalmart extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /**
     * Whether Joomla should load the plugin language files automatically.
     *
     * @var    boolean
     * @since  0.0.1
     */
    protected $autoloadLanguage = true;

    /**
     * Returns the events handled by the plugin.
     *
     * @return  array<string, string>  Listener method names keyed by event name.
     *
     * @since   2.0.0
     */
    public static function getSubscribedEvents(): array
    {
        return ['onGetUrls' => 'onGetUrls'];
    }

    /**
     * Appends eligible category and product URLs to the sitemap.
     *
     * @param   Event  $event  The JL Sitemap event containing the URL list and sitemap settings.
     *
     * @return  void
     *
     * @since   0.0.1
     */
    public function onGetUrls(Event $event): void
    {
        $addCategories = (bool) $this->params->get('categories_enable', 1);
        $addProducts   = (bool) $this->params->get('products_enable', 1);

        if ((!$addCategories && !$addProducts) || !ComponentHelper::isEnabled('com_radicalmart')) {
            return;
        }

        // In the console the application language can differ from the global language.
        $this->loadLanguage();
        [$urls, $config] = $event->getArguments();
        $languages       = $this->routeLanguages($config);
        $catalog         = new Catalog($this->getDatabase(), array_keys($languages));
        $categories      = $catalog->categories($addCategories && $this->params->get('categories_images_enable', 1));
        $selected        = $this->categoryIds('categories_include');
        $include         = (bool) $this->params->get('categories_mode', 1);
        $shop            = ComponentHelper::getParams('com_radicalmart');
        $robots          = $shop->get('robots') ?: $config->get('siteRobots', '');
        $categoryRobots  = $shop->get('seo_category_robots') ?: $robots;
        $productRobots   = $shop->get('seo_product_robots') ?: $robots;
        $groups          = [];

        foreach ($categories as $id => $category) {
            // Product routes also need categories excluded from the sitemap.
            CategoryMapping::setMappings($id, $category->alias, (int) $category->parent_id);
            $category->slug          = RouteHelper::createSlug($id, $category->alias);
            $params                  = new Registry($category->params);
            $category->productRobots = $params->get('seo_product_robots') ?: $productRobots;

            if (!$addCategories || $id <= 1 || !$category->visible) {
                continue;
            }

            if ($selected && \in_array($id, $selected, true) !== $include) {
                continue;
            }

            if ($this->noIndex($params->get('seo_category_robots') ?: $categoryRobots)) {
                continue;
            }

            $language       = $languages[$category->language] ?? null;
            $category->link = RouteHelper::getCategoryViewRoute($category->slug, $language);
            $urls[]         = $this->makeUrl('categories', $category, $config, $groups);
        }

        if ($addProducts) {
            $ids             = $this->categoryIds('products_categories_include');
            $images          = (bool) $this->params->get('products_images_enable', 1);
            $defaultLanguage = $config->get('defaultLanguage');

            foreach ($catalog->products($ids, $images) as $product) {
                $product->link = $this->productLink($product, $categories, $languages, $defaultLanguage);

                if ($product->link !== null) {
                    $urls[] = $this->makeUrl('products', $product, $config, $groups);
                }
            }
        }

        // Only link translations which passed the same publication, language and sitemap filters.
        foreach ($groups as $translations) {
            if (\count($translations) < 2) {
                continue;
            }

            $links = array_map(static fn ($url) => $url->loc, $translations);

            foreach ($translations as $url) {
                $url->alternates = $links;
            }
        }

        $event->setArgument('0', $urls);
    }

    /**
     * Builds the product route, falling back to the main category when necessary.
     *
     * @param   \stdClass              $product          The product record.
     * @param   array<int, \stdClass>  $categories       Published categories keyed by ID.
     * @param   array<string, string>  $languages        Route language codes keyed by language tag.
     * @param   string|null            $defaultLanguage  The default language tag for language-neutral pages.
     *
     * @return  string|null  The internal route, or null if the product is excluded from the sitemap.
     *
     * @since   2.0.0
     */
    private function productLink(
        \stdClass $product,
        array $categories,
        array $languages,
        ?string $defaultLanguage
    ): ?string {
        $category = $categories[$product->category] ?? null;

        if (!$category) {
            return null;
        }

        $params = new Registry($product->params);

        if ($this->noIndex($params->get('seo_product_robots') ?: $category->productRobots)) {
            return null;
        }

        $language = $product->language === '*' ? $category->language : $product->language;
        $current  = $language === '*' ? $defaultLanguage : $language;

        if ($languages && $category->language !== '*' && $category->language !== $current) {
            return null;
        }

        $route = $categories[$product->category_route] ?? $category;

        if ($languages && $route->language !== '*' && $route->language !== $current) {
            $route = $category;
        }

        $slug = RouteHelper::createSlug($product->id, $product->alias);

        return RouteHelper::getProductRoute($slug, $route->slug, $languages[$language] ?? null);
    }

    /**
     * Gets the languages available to guests for use in RadicalMart routes.
     *
     * @param   Registry  $config  The JL Sitemap settings.
     *
     * @return  array<string, string>  Language tags for SEF routing or URL codes for plain links, keyed by tag.
     *
     * @since   2.0.0
     */
    private function routeLanguages(Registry $config): array
    {
        if (!$config->get('multilanguage')) {
            return [];
        }

        $languages = ['*' => '*'];
        $access    = $config->get('guestAccess');
        $sef       = $config->get('siteSef', true);

        if ($access !== null) {
            $access = array_map('intval', (array) $access);
        }

        foreach (LanguageHelper::getLanguages() as $language) {
            if ($access === null || \in_array((int) $language->access, $access, true)) {
                $languages[$language->lang_code] = $sef ? $language->lang_code : $language->sef;
            }
        }

        return $languages;
    }

    /**
     * Gets the category IDs selected in a plugin parameter.
     *
     * @param   string  $key  The name of the category selection parameter.
     *
     * @return  int[]  The selected non-zero category IDs.
     *
     * @since   2.0.0
     */
    private function categoryIds(string $key): array
    {
        return array_filter(array_map('intval', (array) $this->params->get($key, [])));
    }

    /**
     * Checks whether the robots directives prevent indexing.
     *
     * @param   string  $robots  The effective robots directives for the page.
     *
     * @return  boolean  True if the directives include noindex or none.
     *
     * @since   2.0.0
     */
    private function noIndex(string $robots): bool
    {
        return preg_match('/\b(?:noindex|none)\b/i', $robots) === 1;
    }

    /**
     * Creates a sitemap entry and groups it with its translations.
     *
     * @param   string                      $section  The settings prefix, categories or products.
     * @param   \stdClass                   $row      The category or product with its route.
     * @param   Registry                    $config   The JL Sitemap settings.
     * @param   array<string, \stdClass[]>  $groups   Entries grouped by association and language tag.
     *
     * @return  \stdClass  The URL entry for JL Sitemap.
     *
     * @since   2.0.0
     */
    private function makeUrl(string $section, \stdClass $row, Registry $config, array &$groups): \stdClass
    {
        $product = $section === 'products';
        $typeKey = $product
            ? 'PLG_JLSITEMAP_RADICALMART_TYPES_PRODUCT'
            : 'PLG_JLSITEMAP_RADICALMART_TYPES_CATEGORY';

        $url        = new \stdClass();
        $url->type  = $this->getApplication()?->getLanguage()?->_($typeKey) ?? $typeKey;
        $url->title = $row->title;

        // JL Sitemap routes internal links itself only when SEF is enabled.
        $url->loc        = $config->get('siteSef', true) ? $row->link : Uri::root(true) . '/' . $row->link;
        $url->changefreq = $this->params->get($section . '_changefreq', $config->get('changefreq', 'weekly'));
        $url->priority   = $this->params->get($section . '_priority', $config->get('priority', '0.5'));
        $url->exclude    = false;
        $url->alternates = false;

        if ($product) {
            $url->lastmod = $row->modified && !str_starts_with($row->modified, '0000-')
                ? $row->modified
                : $row->created;
        }

        if (!empty($row->association) && $row->language !== '*') {
            $groups[$section . ':' . $row->association][$row->language] = $url;
        }

        if (!empty($row->media) && ($image = $this->imageUrl($row->media))) {
            $url->images = [$image];
        }

        return $url;
    }

    /**
     * Resolves the main image or the first gallery image to an absolute URL.
     *
     * @param   string  $json  The JSON-encoded RadicalMart media field.
     *
     * @return  string|null  The image URL, or null if no usable image was found.
     *
     * @since   2.0.0
     */
    private function imageUrl(string $json): ?string
    {
        $media = json_decode($json, true);
        $image = $media['image'] ?? '';

        if (!$image && \is_array($media['gallery'] ?? null)) {
            foreach ($media['gallery'] as $item) {
                if (($item['type'] ?? 'image') === 'image' && !empty($item['src'])) {
                    $image = $item['src'];
                    break;
                }
            }
        }

        if (!\is_string($image)) {
            return null;
        }

        $image = trim(explode('#', $image, 2)[0]);

        if ($image === '' || $image === '/' || str_starts_with($image, '?')) {
            return null;
        }

        if (str_starts_with($image, '//')) {
            $image = Uri::getInstance()->getScheme() . ':' . $image;
        }

        $parts = parse_url($image);

        if ($parts === false) {
            return null;
        }

        if (isset($parts['scheme'])) {
            return !empty($parts['host']) && \in_array(strtolower($parts['scheme']), ['http', 'https'], true)
                ? $image
                : null;
        }

        return Uri::root() . ltrim($image, '/');
    }
}
