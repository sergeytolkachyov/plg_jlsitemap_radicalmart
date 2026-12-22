<?php

/**
 * @package   JLSitemap - RadicalMart
 * @version   __DEPLOY_VERSION__
 * @author    WebTolk
 * @copyright Copyright (c) 2023 Fictionlabs. All rights reserved.
 * @license   GNU/GPL license: http://www.gnu.org/copyleft/gpl.html
 * @link      https://web-tolk.ru
 */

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

final class Radicalmart extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    protected $autoloadLanguage = true;

    /** @return array<string, string> */
    public static function getSubscribedEvents(): array
    {
        return ['onGetUrls' => 'onGetUrls'];
    }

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

            $category->link = RouteHelper::getCategoryViewRoute($category->slug, $languages[$category->language] ?? null);
            $urls[]         = $this->makeUrl('categories', $category, $config, $groups);
        }

        if ($addProducts) {
            $ids    = $this->categoryIds('products_categories_include');
            $images = (bool) $this->params->get('products_images_enable', 1);

            foreach ($catalog->products($ids, $images) as $product) {
                $product->link = $this->productLink($product, $categories, $languages, $config->get('defaultLanguage'));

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
     * ProductModel requires a published main category in the page language.
     * A separate route category is optional and may fall back to the main one.
     *
     * @param  array<int, \stdClass>  $categories
     * @param  array<string, string>  $languages
     */
    private function productLink(\stdClass $product, array $categories, array $languages, ?string $defaultLanguage): ?string
    {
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
     * SEF routing converts the tag to the URL language code. Plain links bypass that step.
     *
     * @return  array<string, string>
     */
    private function routeLanguages(Registry $config): array
    {
        if (!$config->get('multilanguage')) {
            return [];
        }

        $languages = ['*' => '*'];
        $access    = $config->get('guestAccess');

        foreach (LanguageHelper::getLanguages() as $language) {
            if ($access === null || \in_array($language->access, $access)) {
                $languages[$language->lang_code] = $config->get('siteSef', true) ? $language->lang_code : $language->sef;
            }
        }

        return $languages;
    }

    /** @return int[] */
    private function categoryIds(string $key): array
    {
        return array_filter(array_map('intval', (array) $this->params->get($key, [])));
    }

    private function noIndex(string $robots): bool
    {
        return preg_match('/\b(?:noindex|none)\b/i', $robots) === 1;
    }

    /** @param array<string, array<\stdClass>> $groups */
    private function makeUrl(string $section, \stdClass $row, Registry $config, array &$groups): \stdClass
    {
        $product = $section === 'products';
        $url     = new \stdClass();

        $url->type  = $this->getApplication()->getLanguage()->_($product ? 'PLG_JLSITEMAP_RADICALMART_TYPES_PRODUCT' : 'PLG_JLSITEMAP_RADICALMART_TYPES_CATEGORY');
        $url->title = $row->title;

        // JL Sitemap routes internal links itself only when SEF is enabled.
        $url->loc        = $config->get('siteSef', true) ? $row->link : Uri::root(true) . '/' . $row->link;
        $url->changefreq = $this->params->get($section . '_changefreq', $config->get('changefreq', 'weekly'));
        $url->priority   = $this->params->get($section . '_priority', $config->get('priority', '0.5'));
        $url->exclude    = false;
        $url->alternates = false;

        if ($product) {
            $url->lastmod = $row->modified && !str_starts_with($row->modified, '0000-') ? $row->modified : $row->created;
        }

        if (!empty($row->association) && $row->language !== '*') {
            $groups[$section . ':' . $row->association][$row->language] = $url;
        }

        if (!empty($row->media) && ($image = $this->imageUrl($row->media))) {
            $url->images = [$image];
        }

        return $url;
    }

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
            return Uri::getInstance()->getScheme() . ':' . $image;
        }

        if (parse_url($image, PHP_URL_SCHEME) !== null) {
            return preg_match('~^https?://~i', $image) ? $image : null;
        }

        return Uri::root() . ltrim($image, '/');
    }
}
