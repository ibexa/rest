<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */

namespace Ibexa\Bundle\Rest\DependencyInjection;

use Ibexa\Bundle\Core\DependencyInjection\Configuration\SiteAccessAware\ConfigurationProcessor;
use Ibexa\Bundle\Rest\DependencyInjection\Compiler\ClassNameResourceNamePass;
use Ibexa\Bundle\Rest\DependencyInjection\Compiler\SchemaProviderPass;
use Ibexa\Rest\ApiPlatform\SchemasProviderInterface;
use Ibexa\Rest\Server\Controller as RestController;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader;
use Symfony\Component\HttpKernel\DependencyInjection\ConfigurableExtension;
use Symfony\Component\Yaml\Yaml;

class IbexaRestExtension extends ConfigurableExtension implements PrependExtensionInterface
{
    public const string EXTENSION_NAME = 'ibexa_rest';

    public function getAlias(): string
    {
        return self::EXTENSION_NAME;
    }

    /**
     * @param array<string, mixed> $mergedConfig
     */
    protected function loadInternal(
        array $mergedConfig,
        ContainerBuilder $container
    ): void {
        $this->configureApiPlatformAutotagging($container);

        $container->setParameter('ibexa.rest.strict_mode', $mergedConfig['strict_mode']);

        $loader = new Loader\YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.yml');
        $loader->load('value_object_visitors.yml');
        $loader->load('input_parsers.yml');
        $loader->load('security.yml');
        $loader->load('default_settings.yml');
        $loader->load('serializer.yaml');
        $loader->load('twig.yaml');
        $loader->load('criteria.yaml');
        $loader->load('sort_clauses.yaml');

        $processor = new ConfigurationProcessor($container, 'ibexa.site_access.config');
        $processor->mapConfigArray('rest_root_resources', $mergedConfig);

        if (!empty($mergedConfig['badges'])) {
            (new EditionBadgesProcessor($container))->process($mergedConfig['badges']);
        }
    }

    public function prepend(ContainerBuilder $container): void
    {
        if ($container->hasExtension('nelmio_cors')) {
            $file = __DIR__ . '/../Resources/config/nelmio_cors.yml';
            $config = Yaml::parse(file_get_contents($file));
            $container->prependExtensionConfig('nelmio_cors', $config);
            $container->addResource(new FileResource($file));
        }

        $this->prependRouterConfiguration($container);
        $this->prependJMSTranslation($container);
        $this->prependApiPlatformConfiguration($container);
    }

    private function prependRouterConfiguration(ContainerBuilder $container): void
    {
        $config = ['router' => ['default_router' => ['non_siteaccess_aware_routes' => ['ibexa.rest.']]]];
        $container->prependExtensionConfig('ibexa', $config);
    }

    private function prependJMSTranslation(ContainerBuilder $container): void
    {
        $container->prependExtensionConfig('jms_translation', [
            'configs' => [
                'ibexa_rest' => [
                    'dirs' => [
                        __DIR__ . '/../../',
                    ],
                    'excluded_dirs' => ['Behat', 'Tests', 'node_modules', 'Features'],
                    'output_dir' => __DIR__ . '/../Resources/translations/',
                    'output_format' => 'xliff',
                ],
            ],
        ]);
    }

    private function prependApiPlatformConfiguration(ContainerBuilder $container): void
    {
        if (!$container->hasExtension('api_platform')) {
            return;
        }

        $loader = new Loader\YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('api_platform.yml');

        $config = [
            'title' => 'Ibexa API',
            'version' => '1.0.0',
            'defaults' => [
                'stateless' => true,
                'cache_headers' => [
                    'vary' => ['Content-Type', 'Authorization', 'Origin'],
                ],
                'formats' => [
                    'json' => ['application/json'],
                ],
            ],
            'enable_re_doc' => false,
            'enable_scalar' => false,
            'graphql' => [
                'graphiql' => [
                    'enabled' => false,
                ],
            ],
            'enable_docs' => $container->getParameter('kernel.debug'),
        ];

        $container->prependExtensionConfig('api_platform', $config);
    }

    private function configureApiPlatformAutotagging(ContainerBuilder $container): void
    {
        $container->registerForAutoconfiguration(RestController::class)
            ->addTag(ClassNameResourceNamePass::API_PLATFORM_RESOURCE_SERVICE_TAG);

        $container->registerForAutoconfiguration(SchemasProviderInterface::class)
            ->addTag(SchemaProviderPass::API_PLATFORM_SCHEMA_PROVIDER_SERVICE_TAG);
    }
}
