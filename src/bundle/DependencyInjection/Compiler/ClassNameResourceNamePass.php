<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Bundle\Rest\DependencyInjection\Compiler;

use ApiPlatform\Metadata\ApiResource;
use Ibexa\Bundle\Rest\ApiPlatform\ClassNameResourceNameCollectionFactory;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Collects the v2 controllers documented with API Platform operation attributes into the v2 OpenAPI
 * resource list. Classes with #[ApiResource] are real API Platform resources and are left alone.
 *
 * The controllers must not become resources: API Platform 5 tags every service class carrying any
 * operation attribute with `api_platform.resource` (4.2 only did it for #[ApiResource] classes), so
 * the tag is removed here. Register the pass after the autoconfiguration tags are resolved and
 * before API Platform's AttributeResourcePass, both of which run in TYPE_BEFORE_OPTIMIZATION.
 */
final readonly class ClassNameResourceNamePass implements CompilerPassInterface
{
    public const string API_PLATFORM_RESOURCE_SERVICE_TAG = 'ibexa.api_platform.resource';

    private const string API_PLATFORM_NATIVE_RESOURCE_TAG = 'api_platform.resource';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(ClassNameResourceNameCollectionFactory::class)) {
            return;
        }

        $definition = $container->getDefinition(ClassNameResourceNameCollectionFactory::class);

        $taggedServiceIds = $container->findTaggedServiceIds(self::API_PLATFORM_RESOURCE_SERVICE_TAG);
        foreach ($taggedServiceIds as $id => $attributes) {
            $taggedServiceDefinition = $container->getDefinition($id);
            $class = $taggedServiceDefinition->getClass();
            if ($class === null) {
                continue;
            }

            $reflection = $container->getReflectionClass($class, false);
            if ($reflection !== null && $reflection->getAttributes(ApiResource::class) !== []) {
                continue;
            }

            $taggedServiceDefinition->clearTag(self::API_PLATFORM_NATIVE_RESOURCE_TAG);
            $definition->addMethodCall(
                'addResources',
                [[$taggedServiceDefinition->getClass()]],
            );
        }
    }
}
