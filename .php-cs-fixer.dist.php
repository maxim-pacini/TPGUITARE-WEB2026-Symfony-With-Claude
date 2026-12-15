<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

// config/bundles.php, preload.php et reference.php sont réécrits par Flex : exclus.
$finder = (new Finder())
    ->in(__DIR__)
    ->path(['#^(src|tests|config|migrations)/#', '#^public/index\.php$#'])
    ->name('*.php')
    ->notPath(['#^config/(reference|bundles|preload)\.php$#'])
    ->exclude(['var', 'vendor']);

return (new Config())
    ->setParallelConfig(PhpCsFixer\Runner\Parallel\ParallelConfigFactory::detect())
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        '@Symfony:risky' => true,
        'declare_strict_types' => true,
        'strict_param' => true,
        'ordered_imports' => ['sort_algorithm' => 'alpha'],
        'no_unused_imports' => true,
        'phpdoc_to_comment' => false,
        'yoda_style' => false,
    ])
    ->setFinder($finder)
    ->setCacheFile(__DIR__.'/var/.php-cs-fixer.cache');
