<?php

namespace Joomla\Plugin\JLSitemap\RadicalMart\Tests;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\RadicalMart\Site\Mapping\CategoryMapping;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Event\DispatcherInterface;
use Joomla\Event\Event;
use Joomla\Plugin\JLSitemap\RadicalMart\Extension\Radicalmart;
use Joomla\Registry\Registry;
use PHPUnit\Framework\TestCase;

/**
 * Exercise Joomla's event dispatcher, SQL driver and RadicalMart's route helpers.
 * Only temporary tables on a dedicated connection receive test data.
 */
final class RadicalmartTest extends TestCase
{
    private DatabaseInterface $db;

    protected function setUp(): void
    {
        $config   = new \JConfig();
        $this->db = (new DatabaseFactory())->getDriver('mysqli', [
            'host'     => $config->host,
            'user'     => $config->user,
            'password' => $config->password,
            'database' => $config->db,
            'prefix'   => 'jltest_' . bin2hex(random_bytes(6)) . '_',
        ]);

        $columns = "id INT PRIMARY KEY, title VARCHAR(80), alias VARCHAR(80), state INT DEFAULT 1,
            language VARCHAR(10) DEFAULT '*', params TEXT, media TEXT";

        $this->sql("CREATE TEMPORARY TABLE #__radicalmart_categories (
            $columns, parent_id INT DEFAULT 1, lft INT, " . $this->db->quoteName('show') . ' INT DEFAULT 1)');
        $this->sql("CREATE TEMPORARY TABLE #__radicalmart_products (
            $columns, category INT DEFAULT 2, category_route INT DEFAULT 0, categories_all TEXT,
            modified DATETIME, created DATETIME)");
        $this->sql('CREATE TEMPORARY TABLE #__associations (id INT, context VARCHAR(64), '
            . $this->db->quoteName('key') . ' CHAR(32), PRIMARY KEY (id, context))');

        $this->sql("INSERT INTO #__radicalmart_categories (id,title,alias,lft,state) VALUES
            (1,'Root','root',0,1), (2,'Shop','shop',1,1), (3,'Sale','sale',2,1), (4,'Draft','draft',3,0)");
        $this->sql("INSERT INTO #__radicalmart_products
            (id,title,alias,category,category_route,categories_all,state,created,modified) VALUES
            (1,'A','a',2,3,'1,2,3',1,'2026-02-01','2026-02-02'),
            (2,'B','b',2,0,'1,2,13',1,'2026-03-01',NULL),
            (3,'C','c',4,0,'1,4',1,NULL,NULL),
            (4,'D','d',2,0,'1,2',0,NULL,NULL),
            (5,'E','e',2,0,'1,2',2,NULL,NULL)");
    }

    protected function tearDown(): void
    {
        CategoryMapping::reset();
        $this->db->disconnect();
    }

    private function sql(string $sql): void
    {
        $this->db->setQuery($sql)->execute();
    }

    private function urls(array $params = [], array $options = []): array
    {
        $dispatcher = new Dispatcher();
        $container  = new Container();
        $container->share(DispatcherInterface::class, $dispatcher);
        $container->share(DatabaseInterface::class, $this->db);
        $provider = require \dirname(__DIR__) . '/services/provider.php';
        $provider->register($container);

        $plugin = $container->get(PluginInterface::class);
        self::assertInstanceOf(Radicalmart::class, $plugin);
        $plugin->params = new Registry($params);
        $dispatcher->addSubscriber($plugin);

        $existing = (object) ['title' => 'Other plugin'];
        $urls     = [$existing];
        $settings = new Registry($options);
        $event    = new Event('onGetUrls', [&$urls, &$settings]);
        $dispatcher->dispatch('onGetUrls', $event);

        self::assertSame($existing, array_shift($urls));
        self::assertSame(array_values(array_unique(array_column($urls, 'loc'))), array_column($urls, 'loc'));

        return array_column($urls, null, 'title');
    }

    public function testPublishedItemsAndRouteCategory(): void
    {
        $urls = $this->urls(['products_priority' => '0.9', 'categories_changefreq' => 'daily'], ['priority' => '0.4']);

        self::assertSame(['Shop', 'Sale', 'A', 'B'], array_keys($urls));
        self::assertSame('index.php?option=com_radicalmart&view=category&id=2:shop', $urls['Shop']->loc);
        self::assertSame('index.php?option=com_radicalmart&view=product&id=1:a&category=3:sale', $urls['A']->loc);
        self::assertStringEndsWith('&category=2:shop', $urls['B']->loc);
        self::assertSame('0.9', $urls['A']->priority);
        self::assertSame('0.4', $urls['Sale']->priority);
        self::assertSame('daily', $urls['Shop']->changefreq);
        self::assertSame('2026-02-02 00:00:00', $urls['A']->lastmod);
        self::assertSame('2026-03-01 00:00:00', $urls['B']->lastmod);
    }

    public function testCategoryFiltersAreIndependentAndMatchWholeIds(): void
    {
        $filters = ['categories_include' => ['2'], 'products_categories_include' => ['3']];
        self::assertSame(['Shop', 'A'], array_keys($this->urls($filters)));
        self::assertSame(['Sale', 'A'], array_keys($this->urls($filters + ['categories_mode' => '0'])));
        $products = ['categories_enable' => 0, 'products_categories_include' => [1, 2]];
        self::assertSame(['A', 'B'], array_keys($this->urls($products)));
        self::assertSame(['Shop', 'Sale'], array_keys($this->urls(['products_enable' => 0])));
        self::assertSame([], $this->urls(['categories_enable' => 0, 'products_enable' => 0]));
    }

    public function testHiddenAndNoIndexRules(): void
    {
        $this->sql('UPDATE #__radicalmart_categories SET ' . $this->db->quoteName('show') . ' = 0 WHERE id=3');
        $this->sql(<<<'SQL'
            UPDATE #__radicalmart_categories
            SET params='{"seo_category_robots":"NOINDEX, follow","seo_product_robots":"noindex, nofollow"}'
            WHERE id=2
            SQL);
        $this->sql(<<<'SQL'
            UPDATE #__radicalmart_products SET params='{"seo_product_robots":"index, follow"}' WHERE id=1
            SQL);

        self::assertSame(['A'], array_keys($this->urls()));
    }

    public function testSiteRobotsApplyUnlessOverridden(): void
    {
        $shop     = ComponentHelper::getComponent('com_radicalmart');
        $original = $shop->getParams();
        $options  = ['siteRobots' => 'noindex, nofollow'];

        try {
            $shop->setParams(new Registry());
            self::assertSame([], $this->urls([], $options));
            $indexed = $this->urls([], ['siteRobots' => 'index, nofollow']);
            self::assertSame(['Shop', 'Sale', 'A', 'B'], array_keys($indexed));

            $this->sql(<<<'SQL'
                UPDATE #__radicalmart_categories SET params='{"seo_category_robots":"index, follow"}' WHERE id=2
                SQL);
            $this->sql(<<<'SQL'
                UPDATE #__radicalmart_products SET params='{"seo_product_robots":"index, follow"}' WHERE id=1
                SQL);
            self::assertSame(['Shop', 'A'], array_keys($this->urls([], $options)));
        } finally {
            $shop->setParams($original);
        }
    }

    public function testImagesAndPlainLinks(): void
    {
        $this->sql(<<<'SQL'
            UPDATE #__radicalmart_categories
            SET media='{"image":"/images/a.jpg#joomlaImage://local-images/a.jpg?width=1"}'
            WHERE id=2
            SQL);
        $this->sql(<<<'SQL'
            UPDATE #__radicalmart_categories SET media='{"image":""}' WHERE id=3
            SQL);
        $this->sql(<<<'SQL'
            UPDATE #__radicalmart_products
            SET media='{"image":"https://cdn.example.test/main.jpg","gallery":[{"src":"other.jpg"}]}'
            WHERE id=1
            SQL);
        $this->sql(<<<'SQL'
            UPDATE #__radicalmart_products
            SET media='{"gallery":[{"type":"video","src":"v.mp4"},{"type":"image","src":"images/b.jpg"}]}'
            WHERE id=2
            SQL);

        $urls = $this->urls([], ['siteSef' => false]);
        self::assertStringStartsWith(Uri::root(true) . '/index.php?', $urls['A']->loc);
        self::assertSame([Uri::root() . 'images/a.jpg'], $urls['Shop']->images);
        self::assertFalse(isset($urls['Sale']->images));
        self::assertSame(['https://cdn.example.test/main.jpg'], $urls['A']->images);
        self::assertSame([Uri::root() . 'images/b.jpg'], $urls['B']->images);

        foreach ($this->urls(['categories_images_enable' => 0, 'products_images_enable' => 0]) as $url) {
            self::assertFalse(property_exists($url, 'images'));
        }
    }

    public function testAlternateLinksOnlyReferToSelectedTranslations(): void
    {
        $tags = array_column(LanguageHelper::getLanguages(), 'lang_code');

        if (\count($tags) < 2) {
            self::markTestSkipped('Publish two Joomla content languages for this case.');
        }

        foreach ([1, 2] as $id) {
            $tag = $this->db->quote($tags[$id - 1]);
            $this->sql("UPDATE #__radicalmart_products SET language=$tag WHERE id=$id");
            $this->sql("INSERT INTO #__associations VALUES ($id, 'com_radicalmart.product', 'translation')");
        }

        $options = ['multilanguage' => true];
        $urls    = $this->urls([], $options);
        $links   = [$tags[0] => $urls['A']->loc, $tags[1] => $urls['B']->loc];

        self::assertSame($links, $urls['A']->alternates);
        self::assertSame($links, $urls['B']->alternates);
        self::assertStringEndsWith('&lang=' . $tags[0], $urls['A']->loc);
        self::assertFalse($urls['Shop']->alternates);
        self::assertFalse($this->urls(['products_categories_include' => [3]], $options)['A']->alternates);
    }

    public function testRouteCategoryAndProductMustMatchThePageLanguage(): void
    {
        $languages = LanguageHelper::getLanguages();

        if (\count($languages) < 2) {
            self::markTestSkipped('Publish two Joomla content languages for this case.');
        }

        $main  = $this->db->quote($languages[0]->lang_code);
        $other = $this->db->quote($languages[1]->lang_code);
        $this->sql("UPDATE #__radicalmart_categories SET language=$main WHERE id=2");
        $this->sql("UPDATE #__radicalmart_categories SET language=$other WHERE id=3");
        $this->sql("UPDATE #__radicalmart_products SET language=$other WHERE id=2");

        $options = ['multilanguage' => true, 'siteSef' => false];
        $urls    = $this->urls([], $options);
        self::assertSame(['Shop', 'Sale', 'A'], array_keys($urls));
        self::assertStringEndsWith('&category=2:shop&lang=' . $languages[0]->sef, $urls['A']->loc);
        self::assertStringEndsWith('&lang=' . $languages[1]->sef, $urls['Sale']->loc);
        $access = [(string) $languages[0]->access];
        self::assertArrayHasKey('Shop', $this->urls([], $options + ['guestAccess' => $access]));
        self::assertSame([], $this->urls([], $options + ['guestAccess' => []]));
    }

    public function testInvalidImageSourcesAreNotAdded(): void
    {
        $this->sql(<<<'SQL'
            UPDATE #__radicalmart_products SET media='{"image":"data:image/gif;base64,invalid"}' WHERE id=1
            SQL);
        $this->sql(<<<'SQL'
            UPDATE #__radicalmart_products SET media='{"image":"/"}' WHERE id=2
            SQL);
        $urls = $this->urls(['categories_enable' => 0]);

        self::assertFalse(isset($urls['A']->images));
        self::assertFalse(isset($urls['B']->images));
    }

    public function testRemoteImagesRequireAHost(): void
    {
        $this->sql(<<<'SQL'
            UPDATE #__radicalmart_categories SET media='{"image":"//"}' WHERE id=2
            SQL);
        $this->sql(<<<'SQL'
            UPDATE #__radicalmart_products SET media='{"image":"https://"}' WHERE id=1
            SQL);
        $this->sql(<<<'SQL'
            UPDATE #__radicalmart_products SET media='{"image":"//cdn.example.test/cover.jpg"}' WHERE id=2
            SQL);
        $urls = $this->urls();

        self::assertFalse(isset($urls['Shop']->images));
        self::assertFalse(isset($urls['A']->images));
        self::assertSame([Uri::getInstance()->getScheme() . '://cdn.example.test/cover.jpg'], $urls['B']->images);
    }

    public function testMultipleBatchesWithGaps(): void
    {
        $values = [];

        for ($i = 1; $i <= 1001; ++$i) {
            $id       = $i * 10;
            $values[] = "($id, 'Test $id', 'test-$id', '1,2')";
        }

        $this->sql(
            'INSERT INTO #__radicalmart_products (id, title, alias, categories_all) VALUES ' . implode(',', $values)
        );
        $params = ['categories_enable' => 0, 'products_categories_include' => [2]];
        $urls   = $this->urls($params, ['multilanguage' => true]);

        self::assertCount(1003, $urls);
        self::assertSame('Test 10010', array_key_last($urls));
    }
}
