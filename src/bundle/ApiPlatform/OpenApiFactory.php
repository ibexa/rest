<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Bundle\Rest\ApiPlatform;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\Info;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\Model\Response;
use ApiPlatform\OpenApi\Model\Server;
use ApiPlatform\OpenApi\Model\Tag;
use ApiPlatform\OpenApi\OpenApi;
use ArrayObject;
use Ibexa\Bundle\Rest\ApiPlatform\EditionBadge\EditionBadgeFactoryInterface;
use Ibexa\Contracts\Core\Ibexa;
use Symfony\Component\HttpKernel\KernelInterface;

final readonly class OpenApiFactory implements OpenApiFactoryInterface
{
    /**
     * API Platform 5 describes every path parameter without a description as "<resource short name> identifier".
     * For the v2 controllers the resource is the controller itself, which gives texts like
     * "BookmarkDeleteController identifier": they say nothing to a reader, so they are cleared.
     */
    private const string GENERATED_PATH_PARAMETER_DESCRIPTION_PATTERN = '/^\w+Controller identifier$/';

    /**
     * API Platform 5 describes every tag without a description as "Resource '<tag>' operations.".
     */
    private const string GENERATED_TAG_DESCRIPTION_FORMAT = "Resource '%s' operations.";

    public function __construct(
        private OpenApiFactoryInterface $decorated,
        private SchemasCollectionFactory $schemaCollectionFactory,
        private KernelInterface $kernel,
        private EditionBadgeFactoryInterface $editionBadgeFactory,
        private string $prefix,
    ) {}

    /**
     * @param array<string, mixed> $context
     *
     * @throws \JsonException
     */
    public function __invoke(array $context = []): OpenApi
    {
        $openApi = ($this->decorated)($context);
        $openApi = $openApi->withInfo((new Info('Ibexa DXP REST API', Ibexa::VERSION)));
        $openApi = $this->addSchemas($openApi);

        $this->processPaths($openApi);
        $openApi = $this->removeGeneratedTagDescriptions($openApi);

        return $openApi->withServers([new Server($this->prefix, 'Current server')]);
    }

    private function removeGeneratedTagDescriptions(OpenApi $openApi): OpenApi
    {
        $tags = array_map(
            static fn (Tag $tag): Tag => $tag->getDescription() === sprintf(self::GENERATED_TAG_DESCRIPTION_FORMAT, $tag->getName())
                ? new Tag(
                    name: $tag->getName(),
                    externalDocs: $tag->getExternalDocs(),
                    summary: $tag->getSummary(),
                    parent: $tag->getParent(),
                    kind: $tag->getKind(),
                )
                : $tag,
            $openApi->getTags(),
        );

        return $openApi->withTags($tags);
    }

    private function addSchemas(OpenApi $openApi): OpenApi
    {
        $schemasCollection = $this->schemaCollectionFactory->create();
        $schemas = iterator_to_array($schemasCollection);

        $components = $openApi->getComponents();
        $components = $components->withSchemas(new ArrayObject($schemas));

        return $openApi->withComponents($components);
    }

    /**
     * @throws \JsonException
     */
    private function processPaths(OpenApi $openApi): void
    {
        $paths = $openApi->getPaths();

        /** @var PathItem $pathItem */
        foreach ($paths->getPaths() as $path => $pathItem) {
            $newPathItem = clone $pathItem;

            $methods = [
                'GET' => [$pathItem->getGet(), 'withGet'],
                'PUT' => [$pathItem->getPut(), 'withPut'],
                'POST' => [$pathItem->getPost(), 'withPost'],
                'DELETE' => [$pathItem->getDelete(), 'withDelete'],
                'OPTIONS' => [$pathItem->getOptions(), 'withOptions'],
                'HEAD' => [$pathItem->getHead(), 'withHead'],
                'PATCH' => [$pathItem->getPatch(), 'withPatch'],
                'TRACE' => [$pathItem->getTrace(), 'withTrace'],
            ];
            foreach ($methods as [$operation, $setter]) {
                if ($operation === null || $operation->getResponses() === null) {
                    continue;
                }

                $newOperation = $this->processOperations($operation);
                if ($newOperation !== $operation) {
                    $newPathItem = $newPathItem->$setter($newOperation);
                }
            }

            if ($newPathItem !== $pathItem) {
                $paths->addPath($path, $newPathItem);
            }
        }
    }

    /**
     * @throws \JsonException
     */
    private function processOperations(Operation $operation): Operation
    {
        $newOperation = $operation;
        $newOperation = $this->insertIbexaRequestExample($newOperation);
        $newOperation = $this->insertIbexaResponseExample($newOperation);
        $newOperation = $this->removeGeneratedPathParameterDescriptions($newOperation);

        return $this->insertIbexaEditionBadges($newOperation);
    }

    private function removeGeneratedPathParameterDescriptions(Operation $operation): Operation
    {
        $parameters = $operation->getParameters() ?? [];
        $hasChanges = false;

        foreach ($parameters as $index => $parameter) {
            if (
                $parameter->getIn() !== 'path'
                || preg_match(self::GENERATED_PATH_PARAMETER_DESCRIPTION_PATTERN, $parameter->getDescription()) !== 1
            ) {
                continue;
            }

            $parameters[$index] = $parameter->withDescription('');
            $hasChanges = true;
        }

        return $hasChanges ? $operation->withParameters($parameters) : $operation;
    }

    private function insertIbexaEditionBadges(Operation $operation): Operation
    {
        if (isset($operation->getExtensionProperties()['x-badges'])) {
            return $operation;
        }

        $badges = $this->editionBadgeFactory->getBadgesForOperation($operation);
        if (!empty($badges)) {
            $operation = $operation->withExtensionProperty('x-badges', $badges);
        }

        return $operation;
    }

    private function insertIbexaRequestExample(Operation $operation): Operation
    {
        $requestBody = $operation->getRequestBody();

        if ($requestBody === null) {
            return $operation;
        }

        $content = $requestBody->getContent();

        if ($content === null) {
            return $operation;
        }

        /** @var ArrayObject<string, mixed> $newContent */
        $newContent = new ArrayObject();
        $hasChanges = false;

        foreach ($content as $mediaType => $requestContent) {
            if (!array_key_exists('x-ibexa-example-file', $requestContent)) {
                $newContent[$mediaType] = $requestContent;
                continue;
            }

            $exampleFilePath = $this->kernel->locateResource($requestContent['x-ibexa-example-file']);
            $example = $this->loadExampleFromFile($exampleFilePath);

            $newRequestContent = $requestContent;
            $newRequestContent['example'] = $example;
            unset($newRequestContent['x-ibexa-example-file']);

            $newContent[$mediaType] = $newRequestContent;
            $hasChanges = true;
        }

        if ($hasChanges === true) {
            $newRequestBody = new RequestBody(
                $requestBody->getDescription(),
                $newContent,
                $requestBody->getRequired()
            );

            return $operation->withRequestBody($newRequestBody);
        }

        return $operation;
    }

    /**
     * @throws \JsonException
     */
    private function insertIbexaResponseExample(Operation $operation): Operation
    {
        $newOperation = $operation;

        foreach (($operation->getResponses() ?? []) as $responseCode => $response) {
            if ($response instanceof Response) {
                $content = $response->getContent()?->getArrayCopy();
            } elseif (is_array($response) && array_key_exists('content', $response)) {
                $content = $response['content'];
            } else {
                continue;
            }

            if ($content === null) {
                continue;
            }

            $newContent = $content;

            foreach ($newContent as $mediaType => $responseContent) {
                if (!is_array($responseContent) || !array_key_exists('x-ibexa-example-file', $responseContent)) {
                    continue;
                }

                $exampleFilePath = $this->kernel->locateResource($responseContent['x-ibexa-example-file']);
                $example = $this->loadExampleFromFile($exampleFilePath);
                $newContent[$mediaType]['example'] = $example;
                unset($newContent[$mediaType]['x-ibexa-example-file']);
            }

            if ($newContent === $content) {
                continue;
            }

            $newOperation = $newOperation->withResponse(
                $responseCode,
                $response instanceof Response
                    ? $response->withContent(new ArrayObject($newContent))
                    : new Response($response['description'] ?? (string)$responseCode, new ArrayObject($newContent)),
            );
        }

        return $newOperation;
    }

    /**
     * @return array<string, mixed>|string
     *
     * @throws \JsonException
     */
    private function loadExampleFromFile(string $filePath): array | string
    {
        $fileContent = file_get_contents($filePath);

        if ($fileContent === false) {
            throw new \RuntimeException("Failed to read example file: {$filePath}");
        }

        return $this->isJson($filePath)
            ? $this->parseJsonFile($fileContent, $filePath)
            : $fileContent;
    }

    private function isJson(string $filePath): bool
    {
        return in_array('json', explode('.', pathinfo($filePath, PATHINFO_FILENAME)));
    }

    /**
     * @return array<string, mixed>
     */
    private function parseJsonFile(
        string $fileContent,
        string $filePath
    ): array {
        try {
            return json_decode($fileContent, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException("Failed to parse JSON example file: {$filePath}", 0, $e);
        }
    }
}
