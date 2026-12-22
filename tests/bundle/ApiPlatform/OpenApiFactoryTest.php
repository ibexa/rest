<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\Bundle\Rest\ApiPlatform;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\Info;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\Paths;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\Model\Response;
use ApiPlatform\OpenApi\Model\Tag;
use ApiPlatform\OpenApi\OpenApi;
use ArrayObject;
use Ibexa\Bundle\Rest\ApiPlatform\EditionBadge\EditionBadgeFactoryInterface;
use Ibexa\Bundle\Rest\ApiPlatform\OpenApiFactory;
use Ibexa\Bundle\Rest\ApiPlatform\SchemasCollectionFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;

#[CoversClass(OpenApiFactory::class)]
final class OpenApiFactoryTest extends TestCase
{
    private const string EXAMPLE_REQUEST_FILE = __DIR__ . '/Fixtures/examples/test-request.json.example';
    private const string EXAMPLE_REQUEST_XML_FILE = __DIR__ . '/Fixtures/examples/test-request.xml.example';
    private const string EXAMPLE_RESPONSE_JSON_FILE = __DIR__ . '/Fixtures/examples/test-response.json.example';
    private const string EXAMPLE_RESPONSE_XML_FILE = __DIR__ . '/Fixtures/examples/test-response.xml.example';

    private const string SCHEMA_LOGIN_REQUEST = '#/components/schemas/LoginRequest';
    private const string EXAMPLE_REQUEST_JSON_PATH = '@TestBundle/examples/request.json';
    private const string EXAMPLE_REQUEST_XML_PATH = '@TestBundle/examples/request.xml';

    private OpenApiFactory $factory;

    private OpenApiFactoryInterface & MockObject $decoratedFactory;

    private KernelInterface $kernel;

    protected function setUp(): void
    {
        $this->decoratedFactory = $this->getDecoratedFactoryMock();
        $schemasCollectionFactory = new SchemasCollectionFactory();
        $this->kernel = $this->getKernelStub();
        $editionBadgeFactory = $this->getEditionBadgeFactoryStub();

        $this->factory = new OpenApiFactory(
            $this->decoratedFactory,
            $schemasCollectionFactory,
            $this->kernel,
            $editionBadgeFactory,
            '/api/ibexa/v2'
        );
    }

    public function testInjectsJsonRequestExampleFromFile(): void
    {
        // Given: An operation with x-ibexa-example-file in request body
        $requestBodyContent = [
            'application/json' => [
                'schema' => ['$ref' => self::SCHEMA_LOGIN_REQUEST],
                'x-ibexa-example-file' => self::EXAMPLE_REQUEST_JSON_PATH,
            ],
        ];

        $result = $this->processOpenApiWithRequestBody($requestBodyContent, $this->factory);

        // Then: The request example is injected from file
        $content = $this->getProcessedRequestBodyContent($result);
        $jsonContent = $content['application/json'];

        // Example should be injected
        self::assertArrayHasKey('example', $jsonContent);
        self::assertEquals([
            'username' => 'admin',
            'password' => 'secret',
        ], $jsonContent['example']);

        // x-ibexa-example-file should be removed
        self::assertArrayNotHasKey('x-ibexa-example-file', $jsonContent);
    }

    public function testInjectsXmlRequestExampleFromFile(): void
    {
        // Given: An operation with XML request example
        $requestBodyContent = [
            'application/xml' => [
                'schema' => ['$ref' => self::SCHEMA_LOGIN_REQUEST],
                'x-ibexa-example-file' => self::EXAMPLE_REQUEST_XML_PATH,
            ],
        ];

        $result = $this->processOpenApiWithRequestBody($requestBodyContent, $this->factory);

        // Then: The XML request example is injected as string
        $content = $this->getProcessedRequestBodyContent($result);
        $xmlContent = $content['application/xml'];

        // Example should be injected as string
        self::assertArrayHasKey('example', $xmlContent);
        self::assertIsString($xmlContent['example']);
        self::assertStringContainsString('<LoginRequest>', $xmlContent['example']);
        self::assertStringContainsString('<username>admin</username>', $xmlContent['example']);

        // x-ibexa-example-file should be removed
        self::assertArrayNotHasKey('x-ibexa-example-file', $xmlContent);
    }

    public function testInjectsMultipleMediaTypeRequestExamples(): void
    {
        // Given: An operation with both JSON and XML request examples
        $requestBodyContent = [
            'application/json' => [
                'schema' => ['$ref' => self::SCHEMA_LOGIN_REQUEST],
                'x-ibexa-example-file' => self::EXAMPLE_REQUEST_JSON_PATH,
            ],
            'application/xml' => [
                'schema' => ['$ref' => self::SCHEMA_LOGIN_REQUEST],
                'x-ibexa-example-file' => self::EXAMPLE_REQUEST_XML_PATH,
            ],
        ];

        $result = $this->processOpenApiWithRequestBody($requestBodyContent, $this->factory);

        // Then: Both examples are injected correctly
        $content = $this->getProcessedRequestBodyContent($result);

        // Verify JSON example
        $jsonContent = $content['application/json'];
        self::assertArrayHasKey('example', $jsonContent);
        self::assertEquals([
            'username' => 'admin',
            'password' => 'secret',
        ], $jsonContent['example']);
        self::assertArrayNotHasKey('x-ibexa-example-file', $jsonContent);

        // Verify XML example
        $xmlContent = $content['application/xml'];
        self::assertArrayHasKey('example', $xmlContent);
        self::assertIsString($xmlContent['example']);
        self::assertStringContainsString('<LoginRequest>', $xmlContent['example']);
        self::assertArrayNotHasKey('x-ibexa-example-file', $xmlContent);
    }

    public function testThrowsExceptionWhenRequestExampleFileNotFound(): void
    {
        // Given: An operation with invalid request example file path
        $requestBodyContent = [
            'application/json' => [
                'schema' => ['$ref' => self::SCHEMA_LOGIN_REQUEST],
                'x-ibexa-example-file' => '@TestBundle/examples/non-existent.json',
            ],
        ];

        // Then: Exception is thrown for non-existent file
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown resource: @TestBundle/examples/non-existent.json');

        // When: Factory processes the OpenAPI spec
        $this->processOpenApiWithRequestBody($requestBodyContent, $this->factory);
    }

    public function testThrowsExceptionWhenRequestExampleJsonIsInvalid(): void
    {
        // Create a temporary invalid JSON file
        $invalidJsonFile = __DIR__ . '/Fixtures/examples/invalid.json.example';
        file_put_contents($invalidJsonFile, '{invalid json}');

        try {
            // Update kernel mock to include the invalid file
            $kernel = $this->getKernelStubWithCustomResourceMap([
                '@TestBundle/examples/invalid.json' => $invalidJsonFile,
            ]);

            $factory = new OpenApiFactory(
                $this->decoratedFactory,
                new SchemasCollectionFactory(),
                $kernel,
                $this->getEditionBadgeFactoryStub(),
                '/api/ibexa/v2'
            );

            $requestBodyContent = [
                'application/json' => [
                    'schema' => ['$ref' => self::SCHEMA_LOGIN_REQUEST],
                    'x-ibexa-example-file' => '@TestBundle/examples/invalid.json',
                ],
            ];

            // Then: RuntimeException is thrown for invalid JSON
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage("Failed to parse JSON example file: {$invalidJsonFile}");

            // When: Factory processes the OpenAPI spec
            $this->processOpenApiWithRequestBody($requestBodyContent, $factory);
        } finally {
            // Cleanup
            if (file_exists($invalidJsonFile)) {
                unlink($invalidJsonFile);
            }
        }
    }

    public function testInjectsResponseExamplesFromFileIntoResponseObjects(): void
    {
        // Given: A response object with JSON and XML examples referenced by file
        $response = new Response(
            description: 'Session created.',
            content: new ArrayObject([
                'application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/Session'],
                    'x-ibexa-example-file' => '@TestBundle/examples/response.json',
                ],
                'application/xml' => [
                    'schema' => ['$ref' => '#/components/schemas/Session'],
                    'x-ibexa-example-file' => '@TestBundle/examples/response.xml',
                ],
            ]),
            headers: new ArrayObject(['Location' => ['schema' => ['type' => 'string']]]),
        );

        $result = $this->processOpenApiWithResponse($response);

        // Then: Both examples are injected and the rest of the response is kept
        $processedResponse = $this->getProcessedResponse($result);
        self::assertSame('Session created.', $processedResponse->getDescription());
        self::assertEquals(
            new ArrayObject(['Location' => ['schema' => ['type' => 'string']]]),
            $processedResponse->getHeaders(),
        );

        $content = $processedResponse->getContent();
        self::assertNotNull($content);

        $jsonContent = $content['application/json'];
        self::assertSame(['$ref' => '#/components/schemas/Session'], $jsonContent['schema']);
        self::assertEquals([
            'token' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9',
            'user' => ['id' => 14, 'login' => 'admin'],
        ], $jsonContent['example']);
        self::assertArrayNotHasKey('x-ibexa-example-file', $jsonContent);

        $xmlContent = $content['application/xml'];
        self::assertIsString($xmlContent['example']);
        self::assertStringContainsString('<Session>', $xmlContent['example']);
        self::assertArrayNotHasKey('x-ibexa-example-file', $xmlContent);
    }

    public function testKeepsResponseObjectsWithoutExampleFileUnchanged(): void
    {
        $response = new Response(
            description: 'OK - list returned.',
            content: new ArrayObject([
                'application/json' => ['schema' => ['$ref' => '#/components/schemas/List']],
            ]),
        );

        $result = $this->processOpenApiWithResponse($response);

        self::assertSame($response, $this->getProcessedResponse($result));
    }

    public function testClearsGeneratedPathParameterDescriptions(): void
    {
        $operation = new Operation(
            responses: ['204' => new Response(description: 'Deleted.')],
            parameters: [
                new Parameter('locationId', 'path', 'BookmarkDeleteController identifier'),
                new Parameter('contentId', 'path', 'The ID of the content item.'),
                new Parameter('filter', 'query', 'BookmarkListController identifier'),
            ],
        );

        $paths = new Paths();
        $paths->addPath('/test', new PathItem(delete: $operation));
        $this->decoratedFactory
            ->expects($this->once())
            ->method('__invoke')
            ->willReturn(new OpenApi(new Info('Test API', '1.0'), [], $paths));

        $processedPath = ($this->factory)([])->getPaths()->getPath('/test');
        self::assertNotNull($processedPath);
        $processedOperation = $processedPath->getDelete();
        self::assertNotNull($processedOperation);

        $descriptions = [];
        foreach ($processedOperation->getParameters() ?? [] as $parameter) {
            $descriptions[$parameter->getName()] = $parameter->getDescription();
        }

        self::assertSame(
            [
                'locationId' => '',
                'contentId' => 'The ID of the content item.',
                'filter' => 'BookmarkListController identifier',
            ],
            $descriptions,
        );
    }

    public function testClearsGeneratedTagDescriptions(): void
    {
        $this->decoratedFactory
            ->expects($this->once())
            ->method('__invoke')
            ->willReturn(new OpenApi(
                info: new Info('Test API', '1.0'),
                servers: [],
                paths: new Paths(),
                tags: [
                    new Tag('Bookmark', "Resource 'Bookmark' operations."),
                    new Tag('Section', 'Sections group content items.'),
                ],
            ));

        $tags = ($this->factory)([])->getTags();

        self::assertCount(2, $tags);
        self::assertSame('Bookmark', $tags[0]->getName());
        self::assertNull($tags[0]->getDescription());
        self::assertSame('Sections group content items.', $tags[1]->getDescription());
    }

    private function processOpenApiWithResponse(Response $response): OpenApi
    {
        $operation = new Operation(
            responses: [
                '201' => $response,
            ]
        );

        $paths = new Paths();
        $paths->addPath('/test', new PathItem(post: $operation));

        $openApi = new OpenApi(
            info: new Info(title: 'Test API', version: '1.0'),
            servers: [],
            paths: $paths
        );

        $this->decoratedFactory
            ->expects($this->once())
            ->method('__invoke')
            ->willReturn($openApi);

        return ($this->factory)([]);
    }

    private function getProcessedResponse(OpenApi $result): Response
    {
        $processedPath = $result->getPaths()->getPath('/test');
        self::assertNotNull($processedPath);
        $processedOperation = $processedPath->getPost();
        self::assertNotNull($processedOperation);
        $responses = $processedOperation->getResponses();
        self::assertNotNull($responses);
        self::assertInstanceOf(Response::class, $responses['201']);

        return $responses['201'];
    }

    /**
     * @param array<string, array<string, mixed>> $content
     */
    private function processOpenApiWithRequestBody(
        array $content,
        OpenApiFactory $factory
    ): OpenApi {
        $requestBody = new RequestBody(
            description: 'Login request',
            content: new ArrayObject($content)
        );

        $operation = new Operation(
            requestBody: $requestBody,
            responses: [
                '200' => new Response(description: 'Success'),
            ]
        );

        $paths = new Paths();
        $paths->addPath('/test', new PathItem(post: $operation));

        $openApi = new OpenApi(
            info: new Info(title: 'Test API', version: '1.0'),
            servers: [],
            paths: $paths
        );

        $this->decoratedFactory
            ->expects($this->once())
            ->method('__invoke')
            ->willReturn($openApi);

        return ($factory)([]);
    }

    /**
     * @return ArrayObject<string, mixed>
     */
    private function getProcessedRequestBodyContent(OpenApi $result): ArrayObject
    {
        $processedPath = $result->getPaths()->getPath('/test');
        self::assertNotNull($processedPath);
        $processedOperation = $processedPath->getPost();
        self::assertNotNull($processedOperation);
        $processedRequestBody = $processedOperation->getRequestBody();

        self::assertNotNull($processedRequestBody);
        $content = $processedRequestBody->getContent();
        self::assertNotNull($content);

        return $content;
    }

    private function getDecoratedFactoryMock(): OpenApiFactoryInterface & MockObject
    {
        return $this->createMock(OpenApiFactoryInterface::class);
    }

    private function getKernelStub(): KernelInterface & Stub
    {
        $kernelMock = self::createStub(KernelInterface::class);

        $kernelMock
            ->method('locateResource')
            ->willReturnCallback(static function (string $path): string {
                return match ($path) {
                    self::EXAMPLE_REQUEST_JSON_PATH => self::EXAMPLE_REQUEST_FILE,
                    self::EXAMPLE_REQUEST_XML_PATH => self::EXAMPLE_REQUEST_XML_FILE,
                    '@TestBundle/examples/response.json' => self::EXAMPLE_RESPONSE_JSON_FILE,
                    '@TestBundle/examples/response.xml' => self::EXAMPLE_RESPONSE_XML_FILE,
                    default => throw new \InvalidArgumentException("Unknown resource: $path"),
                };
            });

        return $kernelMock;
    }

    private function getEditionBadgeFactoryStub(): EditionBadgeFactoryInterface & Stub
    {
        $editionBadgeFactoryMock = self::createStub(EditionBadgeFactoryInterface::class);

        $editionBadgeFactoryMock
            ->method('getBadgesForOperation')
            ->willReturn([]);

        return $editionBadgeFactoryMock;
    }

    /**
     * @param array<string, string> $resourceMap
     */
    private function getKernelStubWithCustomResourceMap(array $resourceMap): KernelInterface & Stub
    {
        $kernelMock = self::createStub(KernelInterface::class);

        $kernelMock
            ->method('locateResource')
            ->willReturnCallback(static function (string $path) use ($resourceMap): string {
                if (isset($resourceMap[$path])) {
                    return $resourceMap[$path];
                }

                throw new \InvalidArgumentException("Unknown resource: $path");
            });

        return $kernelMock;
    }
}
