<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\Bundle\Rest\DependencyInjection\Compiler;

use Ibexa\Bundle\Rest\ApiPlatform\ClassNameResourceNameCollectionFactory;
use Ibexa\Bundle\Rest\DependencyInjection\Compiler\ClassNameResourceNamePass;
use Ibexa\Tests\Bundle\Rest\DependencyInjection\Compiler\Fixtures\ApiResourceFixture;
use Ibexa\Tests\Bundle\Rest\DependencyInjection\Compiler\Fixtures\OperationOnlyFixture;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

final class ClassNameResourceNamePassTest extends TestCase
{
    private const string API_PLATFORM_RESOURCE_TAG = 'api_platform.resource';

    /**
     * @return iterable<string, array{bool}>
     */
    public static function provideForAddsOperationOnlyClassWithoutApiPlatformTag(): iterable
    {
        yield 'tagged by API Platform' => [true];
        yield 'not tagged by API Platform' => [false];
    }

    /**
     * @dataProvider provideForAddsOperationOnlyClassWithoutApiPlatformTag
     */
    public function testAddsOperationOnlyClassWithoutApiPlatformTag(bool $withApiPlatformTag): void
    {
        $container = $this->buildContainer();
        $container->setDefinition(
            'controller',
            $this->buildTaggedDefinition(OperationOnlyFixture::class, $withApiPlatformTag)
        );

        (new ClassNameResourceNamePass())->process($container);

        self::assertSame([[OperationOnlyFixture::class]], $this->getAddedResources($container));
        self::assertFalse($container->getDefinition('controller')->hasTag(self::API_PLATFORM_RESOURCE_TAG));
    }

    public function testIgnoresApiResourceClassAndKeepsApiPlatformTag(): void
    {
        $container = $this->buildContainer();
        $container->setDefinition('resource', $this->buildTaggedDefinition(ApiResourceFixture::class, true));

        (new ClassNameResourceNamePass())->process($container);

        self::assertSame([], $this->getAddedResources($container));
        self::assertTrue($container->getDefinition('resource')->hasTag(self::API_PLATFORM_RESOURCE_TAG));
    }

    private function buildContainer(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setDefinition(ClassNameResourceNameCollectionFactory::class, new Definition());

        return $container;
    }

    private function buildTaggedDefinition(
        string $class,
        bool $withApiPlatformTag
    ): Definition {
        $definition = new Definition($class);
        $definition->addTag(ClassNameResourceNamePass::API_PLATFORM_RESOURCE_SERVICE_TAG);
        if ($withApiPlatformTag) {
            $definition->addTag(self::API_PLATFORM_RESOURCE_TAG);
        }

        return $definition;
    }

    /**
     * @return list<array<class-string>>
     */
    private function getAddedResources(ContainerBuilder $container): array
    {
        $resources = [];
        foreach ($container->getDefinition(ClassNameResourceNameCollectionFactory::class)->getMethodCalls() as [$method, $arguments]) {
            self::assertSame('addResources', $method);
            $resources[] = $arguments[0];
        }

        return $resources;
    }
}
