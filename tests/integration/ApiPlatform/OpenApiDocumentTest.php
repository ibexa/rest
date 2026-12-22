<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\Integration\Rest\ApiPlatform;

use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use Ibexa\Contracts\Test\Core\IbexaKernelTestCase;
use Ibexa\Rest\Server\Controller as RestController;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Builds the whole REST OpenAPI document, the same way `ibexa:openapi` does,
 * and checks that every schema reference in it points to a registered schema.
 */
#[CoversNothing]
final class OpenApiDocumentTest extends IbexaKernelTestCase
{
    private const string SCHEMA_REFERENCE_PREFIX = '#/components/schemas/';

    private const string COMPONENT_SCHEMA_LOCATION_PREFIX = '/components/schemas/';

    /**
     * Schemas registered by ibexa/product-catalog, which this kernel does not install,
     * keyed by the component allowed to reference them (`SummaryEntry` is used by ibexa/cart).
     *
     * @var array<string, list<string>>
     */
    private const array SCHEMAS_REGISTERED_BY_PRODUCT_CATALOG = [
        'SummaryEntry' => [
            'Product',
            'RestPriceWrapper',
            'VatCategory',
        ],
    ];

    protected function setUp(): void
    {
        self::bootKernel();
    }

    public function testOpenApiCommandPrintsDocumentWithPaths(): void
    {
        self::assertNotNull(self::$kernel);
        $command = (new Application(self::$kernel))->find('ibexa:openapi');
        $tester = new CommandTester($command);

        self::assertSame(Command::SUCCESS, $tester->execute([]));

        $document = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        self::assertIsArray($document['paths']);
        self::assertNotEmpty($document['paths'], 'The OpenAPI document has no paths.');
    }

    public function testAllSchemaReferencesResolve(): void
    {
        $document = $this->buildDocument();

        self::assertIsArray($document['paths']);
        self::assertNotEmpty($document['paths'], 'The OpenAPI document has no paths.');
        self::assertIsArray($document['components']);
        self::assertIsArray($document['components']['schemas']);
        $schemas = $document['components']['schemas'];

        $unresolved = [];
        foreach ($this->collectReferences($document) as $location => $reference) {
            if (!str_starts_with($reference, self::SCHEMA_REFERENCE_PREFIX)) {
                $unresolved[] = sprintf('%s: %s (not a schema reference)', $location, $reference);
                continue;
            }

            $schemaName = substr($reference, strlen(self::SCHEMA_REFERENCE_PREFIX));
            if (
                !array_key_exists($schemaName, $schemas)
                && !$this->isRegisteredByProductCatalog($location, $schemaName)
            ) {
                $unresolved[] = sprintf('%s: %s', $location, $reference);
            }
        }

        self::assertSame([], $unresolved, 'Unresolved references in the OpenAPI document.');
    }

    /**
     * The v2 controllers carry operation attributes only to describe themselves in the v2 document;
     * API Platform must not turn them into resources of its own (and routes under `/api/`).
     */
    public function testV2ControllersAreNotApiPlatformResources(): void
    {
        $factory = $this->getIbexaTestCore()->getServiceByClassName(
            ResourceNameCollectionFactoryInterface::class,
            'api_platform.metadata.resource.name_collection_factory',
        );

        $controllers = [];
        foreach ($factory->create() as $resourceClass) {
            if (is_a($resourceClass, RestController::class, true)) {
                $controllers[] = $resourceClass;
            }
        }

        self::assertSame([], $controllers, 'v2 REST controllers registered as API Platform resources.');
    }

    /**
     * API Platform 5 fills empty path parameter and tag descriptions with texts built from the resource name,
     * which for the v2 controllers is the controller class ("BookmarkDeleteController identifier").
     */
    public function testDocumentHasNoGeneratedDescriptions(): void
    {
        $document = $this->buildDocument();

        self::assertIsArray($document['paths']);
        $generated = [];
        foreach ($document['paths'] as $path => $pathItem) {
            self::assertIsArray($pathItem);
            foreach ($pathItem as $method => $operation) {
                if (!is_array($operation) || !isset($operation['parameters']) || !is_array($operation['parameters'])) {
                    continue;
                }

                foreach ($operation['parameters'] as $parameter) {
                    self::assertIsArray($parameter);
                    $description = $parameter['description'] ?? '';
                    if (is_string($description) && str_ends_with($description, 'Controller identifier')) {
                        $generated[] = sprintf('%s %s: %s', $method, $path, $description);
                    }
                }
            }
        }

        foreach ($document['tags'] ?? [] as $tag) {
            self::assertIsArray($tag);
            $description = $tag['description'] ?? '';
            if (is_string($description) && str_starts_with($description, "Resource '")) {
                $generated[] = sprintf('tag: %s', $description);
            }
        }

        self::assertSame([], $generated, 'Generated descriptions in the OpenAPI document.');
    }

    public function testKernelBootsWithoutDebug(): void
    {
        self::ensureKernelShutdown();

        self::bootKernel(['debug' => false]);

        self::assertNotNull(self::$kernel);
        self::assertFalse(self::$kernel->isDebug());
    }

    private function isRegisteredByProductCatalog(
        string $location,
        string $schemaName
    ): bool {
        foreach (self::SCHEMAS_REGISTERED_BY_PRODUCT_CATALOG as $component => $schemaNames) {
            if (
                str_starts_with($location, self::COMPONENT_SCHEMA_LOCATION_PREFIX . $component . '/')
                && in_array($schemaName, $schemaNames, true)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDocument(): array
    {
        $factory = $this->getIbexaTestCore()->getServiceByClassName(
            OpenApiFactoryInterface::class,
            'ibexa.api_platform.ibexa_openapi.factory',
        );
        $normalizer = $this->getIbexaTestCore()->getServiceByClassName(
            NormalizerInterface::class,
            'api_platform.openapi.normalizer',
        );

        $document = $normalizer->normalize($factory(), 'json');
        self::assertIsArray($document);

        /** @var array<string, mixed> $document */
        return $document;
    }

    /**
     * @param array<mixed> $node
     *
     * @return iterable<string, string>
     */
    private function collectReferences(
        array $node,
        string $path = ''
    ): iterable {
        foreach ($node as $key => $value) {
            $location = $path . '/' . $key;
            if ($key === '$ref' && is_string($value)) {
                yield $path => $value;
            } elseif (is_array($value)) {
                yield from $this->collectReferences($value, $location);
            }
        }
    }
}
