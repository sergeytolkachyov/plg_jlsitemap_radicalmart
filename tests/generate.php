<?php

use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Console\Application;
use Joomla\Console\Command\AbstractCommand;
use Joomla\Session\SessionInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

$root = getenv('JOOMLA_ROOT');

if (PHP_SAPI !== 'cli' || !$root || !is_file($root . '/configuration.php')) {
    throw new RuntimeException('Run from CLI with JOOMLA_ROOT set to a Joomla test site.');
}

// phpcs:disable PSR1.Files.SideEffects
\define('_JEXEC', 1);
\define('JPATH_BASE', realpath($root));
// phpcs:enable PSR1.Files.SideEffects
require JPATH_BASE . '/includes/defines.php';
require JPATH_BASE . '/includes/framework.php';

$container = Factory::getContainer();

foreach (['session', Session::class, Joomla\Session\Session::class, SessionInterface::class] as $alias) {
    $container->alias($alias, 'session.cli');
}

$app                  = $container->get(Application::class);
Factory::$application = $app;

$app->addCommand(new class () extends AbstractCommand {
    protected static $defaultName = 'sitemap:check';

    protected function configure(): void
    {
        $this->setDescription('Regenerate the test site sitemap and verify RadicalMart links in the written XML.');
        $this->addArgument('products', InputArgument::REQUIRED, 'Expected product URLs');
        $this->addArgument('categories', InputArgument::REQUIRED, 'Expected category URLs');
    }

    protected function doExecute(InputInterface $input, OutputInterface $output): int
    {
        if (!$input->getOption('live-site')) {
            throw new InvalidArgumentException('Supply --live-site with the test site URL.');
        }

        $model = Factory::getApplication()->bootComponent('com_jlsitemap')->getMVCFactory()
            ->createModel('Sitemap', 'Site', ['ignore_request' => true]);
        $result = $model->generate();

        if (!$result) {
            throw new RuntimeException($model->getError());
        }

        $locations      = [];
        $imageNamespace = 'http://www.google.com/schemas/sitemap-image/1.1';

        foreach ($result->files as $file) {
            if (!str_ends_with($file, '.xml')) {
                continue;
            }

            $xml = simplexml_load_file($file, SimpleXMLElement::class, LIBXML_NONET);

            if (!$xml || ($xml->getDocNamespaces()[''] ?? '') !== 'http://www.sitemaps.org/schemas/sitemap/0.9') {
                throw new RuntimeException('Invalid sitemap XML.');
            }

            foreach ($xml->url as $url) {
                $loc = (string) $url->loc;

                if (!preg_match('~^https?://[^/]+/~', $loc) || isset($locations[$loc])) {
                    throw new RuntimeException('Invalid or duplicate URL in sitemap.');
                }

                $locations[$loc] = [];

                foreach ($url->children($imageNamespace)->image as $image) {
                    $locations[$loc][] = (string) $image->children($imageNamespace)->loc;
                }
            }
        }

        if (\count($locations) !== \count($result->includes)) {
            throw new RuntimeException('XML and JL Sitemap URL counts differ.');
        }

        foreach (['products' => 'PRODUCT', 'categories' => 'CATEGORY'] as $name => $type) {
            $key   = 'PLG_JLSITEMAP_RADICALMART_TYPES_' . $type;
            $label = Factory::getApplication()->getLanguage()->_($key);

            if ($label === $key && (int) $input->getArgument($name) > 0) {
                throw new RuntimeException('Missing translation for ' . $key);
            }

            $count = 0;

            foreach ($result->includes as $row) {
                if (!\in_array($label, $row->get('type'), true)) {
                    continue;
                }

                $loc = html_entity_decode($row->get('loc'), ENT_QUOTES | ENT_XML1, 'UTF-8');

                if (!isset($locations[$loc])) {
                    throw new RuntimeException('A RadicalMart URL is missing from the XML.');
                }

                if (\count($locations[$loc]) !== \count($row->get('images') ?: [])) {
                    throw new RuntimeException('Unexpected number of images for ' . $loc);
                }

                foreach ($locations[$loc] as $src) {
                    if (!preg_match('~^https?://[^/]+/.+~', $src)) {
                        throw new RuntimeException('Missing or invalid image URL for ' . $loc);
                    }
                }

                ++$count;
            }

            $output->writeln($name . ' = ' . $count);

            if ((string) $count !== $input->getArgument($name)) {
                throw new RuntimeException('Unexpected number of ' . $name . ' in XML.');
            }
        }

        $output->writeln('Verified ' . \count($locations) . ' XML URLs.');

        return 0;
    }
});

$app->execute();
