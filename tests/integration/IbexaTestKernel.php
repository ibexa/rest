<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\Integration\Rest;

use Hautelook\TemplatedUriBundle\HautelookTemplatedUriBundle;
use Ibexa\Bundle\Rest\IbexaRestBundle;
use Ibexa\Bundle\Test\Core\IbexaTestCoreBundle;
use Ibexa\Contracts\Rest\UriParser\UriParserInterface;
use Ibexa\Contracts\Test\Core\IbexaTestKernel as CoreIbexaTestKernel;
use Ibexa\Rest\Server\Controller\Root as RestRootController;
use Ibexa\Rest\Server\Controller\URLAlias as URLAliasController;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class IbexaTestKernel extends CoreIbexaTestKernel
{
    public function registerBundles(): iterable
    {
        yield from parent::registerBundles();

        yield new IbexaTestCoreBundle();

        yield new HautelookTemplatedUriBundle();
        yield new IbexaRestBundle();
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        parent::registerContainerConfiguration($loader);

        $loader->load(static function (ContainerBuilder $container): void {
            self::addSyntheticService($container, JWTTokenManagerInterface::class);

            self::loadRouting($container);
            self::loadSiteAccessConfiguration($container);
        });
    }

    protected static function getExposedServicesByClass(): iterable
    {
        yield from parent::getExposedServicesByClass();
        yield RestRootController::class;
        yield URLAliasController::class;
        yield UriParserInterface::class;
    }

    private static function loadSiteAccessConfiguration(ContainerBuilder $container): void
    {
        $container->loadFromExtension('ibexa', [
            'system' => [
                'default' => [
                    'languages' => ['eng-GB'],
                ],
            ],
        ]);
    }

    private static function loadRouting(ContainerBuilder $container): void
    {
        $container->loadFromExtension('framework', [
            'router' => [
                'resource' => __DIR__ . '/Resources/test_routing.yaml',
            ],
        ]);
    }
}
