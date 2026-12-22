<?php

/**
 * @package   JLSitemap - RadicalMart
 * @version   __DEPLOY_VERSION__
 * @author    WebTolk
 * @license   GNU General Public License version 2 or later
 */

namespace Joomla\Plugin\JLSitemap\RadicalMart\Sitemap;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Database\QueryInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Read only the fields needed for the sitemap, independently of storefront pagination.
 */
final class Catalog
{
    private const BATCH_SIZE = 500;

    /** @param string[] $languages */
    public function __construct(private DatabaseInterface $db, private array $languages)
    {
    }

    /**
     * Keep all published categories for routing, including those hidden from category lists.
     *
     * @return  array<int, \stdClass>
     */
    public function categories(bool $images): array
    {
        $query = $this->itemsQuery('category', '#__radicalmart_categories', $images)
            ->select(['i.parent_id', $this->db->quoteName('i.show', 'visible')])
            ->order('i.lft ASC');

        return $this->db->setQuery($query)->loadObjectList('id');
    }

    /**
     * RadicalMart stores all memberships (including ancestors) as comma-separated IDs.
     *
     * @param   int[]  $categoryIds
     *
     * @return  \Generator<int, \stdClass>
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
