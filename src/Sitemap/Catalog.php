<?php

/**
 * @package   JLSitemap - RadicalMart
 * @version   __DEPLOY_VERSION__
 * @author    WebTolk
 * @license   GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace Joomla\Plugin\JLSitemap\RadicalMart\Sitemap;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Reads RadicalMart records for JL Sitemap independently of storefront pagination.
 *
 * @since  2.0.0
 */
final class Catalog
{
    /**
     * Maximum number of products to load per query.
     *
     * @since  2.0.0
     */
    private const BATCH_SIZE = 500;

    /**
     * Creates a catalog reader for the languages included in the sitemap.
     *
     * @param   DatabaseInterface  $db         The database connection.
     * @param   string[]           $languages  Allowed language tags, or an empty array to include all languages.
     *
     * @since   2.0.0
     */
    public function __construct(private readonly DatabaseInterface $db, private readonly array $languages)
    {
    }

    /**
     * Loads published categories, including hidden categories needed for product routes.
     *
     * @param   boolean  $images  Whether to load category media.
     *
     * @return  array<int, \stdClass>  Category records keyed by ID in tree order.
     *
     * @since   2.0.0
     */
    public function categories(bool $images): array
    {
        $query = $this->itemsQuery('category', '#__radicalmart_categories', $images)
            ->select(['i.parent_id', $this->db->quoteName('i.show', 'visible')])
            ->order('i.lft ASC');

        return $this->db->setQuery($query)->loadObjectList('id');
    }

    /**
     * Reads published products in batches, matching direct and ancestor categories.
     *
     * @param   int[]    $categoryIds  Category IDs to match, or an empty array to include all categories.
     * @param   boolean  $images       Whether to load product media.
     *
     * @return  \Generator<int, \stdClass>  Product records in ascending ID order.
     *
     * @since   2.0.0
     */
    public function products(array $categoryIds, bool $images): \Generator
    {
        $query = $this->itemsQuery('product', '#__radicalmart_products', $images)
            ->select(['i.category', 'i.category_route', 'i.created', 'i.modified'])
            ->order('i.id ASC')
            ->setLimit(self::BATCH_SIZE);

        if ($categoryIds) {
            $matches = [];

            foreach ($categoryIds as $id) {
                $matches[] = $query->findInSet((string) (int) $id, 'i.categories_all');
            }

            $query->extendWhere('AND', $matches, 'OR');
        }

        $lastId = 0;

        do {
            $batch = clone $query;
            $batch->where('i.id > ' . $lastId);
            $rows = $this->db->setQuery($batch)->loadObjectList();

            foreach ($rows as $row) {
                $lastId = (int) $row->id;
                yield $row;
            }
        } while (\count($rows) === self::BATCH_SIZE);
    }

    /**
     * Builds the shared query for published items and their language associations.
     *
     * @param   string   $type    The association type, category or product.
     * @param   string   $table   The RadicalMart table to query.
     * @param   boolean  $images  Whether to select the media field.
     *
     * @return  QueryInterface  The query for the requested item type.
     *
     * @since   2.0.0
     */
    private function itemsQuery(string $type, string $table, bool $images): QueryInterface
    {
        $db    = $this->db;
        $query = $db->createQuery()
            ->select(['i.id', 'i.title', 'i.alias', 'i.language', 'i.params'])
            ->from($db->quoteName($table, 'i'))
            ->where('i.state = 1');

        if ($images) {
            $query->select('i.media');
        }

        if ($this->languages) {
            $query->select($db->quoteName('a.key', 'association'))
                ->join(
                    'LEFT',
                    $db->quoteName('#__associations', 'a'),
                    'a.id = i.id AND a.context = ' . $db->quote('com_radicalmart.' . $type)
                )
                ->whereIn('i.language', $this->languages, ParameterType::STRING);
        }

        return $query;
    }
}
