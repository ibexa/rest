<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\Integration\Rest\Server\Controller;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\URLAliasService;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Contracts\Core\Repository\Values\Content\URLAlias;
use Ibexa\Contracts\Test\Core\IbexaKernelTestCase;
use Ibexa\Rest\Server\Controller\URLAlias as URLAliasController;
use Ibexa\Rest\Server\Values\CachedValue;
use Ibexa\Rest\Server\Values\NoContent;
use Ibexa\Rest\Server\Values\URLAliasRefList;
use Symfony\Component\HttpFoundation\Request;

/**
 * @covers \Ibexa\Rest\Server\Controller\URLAlias::deleteURLAlias
 * @covers \Ibexa\Rest\Server\Controller\URLAlias::listLocationURLAliases
 * @covers \Ibexa\Rest\Server\Controller\URLAlias::loadURLAlias
 */
final class URLAliasTest extends IbexaKernelTestCase
{
    /**
     * Language outside the prioritized languages configured for the test SiteAccess.
     */
    private const NON_PRIORITIZED_LANGUAGE_CODE = 'nor-NO';

    private const LOCATION_ID = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $ibexaTestCore = $this->getIbexaTestCore();
        $ibexaTestCore->loadSchema();
        $ibexaTestCore->loadFixtures();
        $ibexaTestCore->setAdministratorUser();
    }

    /**
     * Regression test for IBX-11423: a custom URL alias created in a language which is not
     * in the prioritized languages list must be removable via DELETE /content/urlaliases/{id}.
     */
    public function testDeleteCustomUrlAliasInNonPrioritizedLanguage(): void
    {
        $location = $this->getIbexaTestCore()->getLocationService()->loadLocation(self::LOCATION_ID);
        $urlAlias = $this->createCustomUrlAliasInNonPrioritizedLanguage($location);

        self::assertContains(
            $urlAlias->id,
            $this->getCustomAliasIds($location),
            'Sanity check: the custom URL alias should exist before removal.'
        );

        $controller = $this->getIbexaTestCore()->getServiceByClassName(URLAliasController::class);
        $result = $controller->deleteURLAlias($urlAlias->id);

        self::assertInstanceOf(NoContent::class, $result);
        self::assertNotContains(
            $urlAlias->id,
            $this->getCustomAliasIds($location),
            'The custom URL alias in a non-prioritized language should have been removed.'
        );
    }

    /**
     * GET /content/urlaliases/{id} keeps filtering by the prioritized languages.
     */
    public function testLoadCustomUrlAliasInNonPrioritizedLanguageThrowsNotFound(): void
    {
        $location = $this->getIbexaTestCore()->getLocationService()->loadLocation(self::LOCATION_ID);
        $urlAlias = $this->createCustomUrlAliasInNonPrioritizedLanguage($location);

        $controller = $this->getIbexaTestCore()->getServiceByClassName(URLAliasController::class);

        $this->expectException(NotFoundException::class);
        $controller->loadURLAlias($urlAlias->id);
    }

    /**
     * Regression test for IBX-11423: a custom URL alias created in a language which is not
     * in the prioritized languages list must be listed by GET /content/locations/{path}/urlaliases,
     * so that it can be found and deleted.
     */
    public function testListLocationCustomUrlAliasesIncludesNonPrioritizedLanguage(): void
    {
        $location = $this->getIbexaTestCore()->getLocationService()->loadLocation(self::LOCATION_ID);
        $urlAlias = $this->createCustomUrlAliasInNonPrioritizedLanguage($location);

        $controller = $this->getIbexaTestCore()->getServiceByClassName(URLAliasController::class);
        $locationPath = trim($location->getPathString(), '/');
        $result = $controller->listLocationURLAliases(
            $locationPath,
            Request::create("/api/ibexa/v2/content/locations/{$locationPath}/urlaliases", 'GET', ['custom' => 'true'])
        );

        self::assertInstanceOf(CachedValue::class, $result);
        self::assertInstanceOf(URLAliasRefList::class, $result->value);
        self::assertContains(
            $urlAlias->id,
            array_map(
                static fn (URLAlias $alias): string => $alias->id,
                is_array($result->value->urlAliases) ? $result->value->urlAliases : iterator_to_array($result->value->urlAliases)
            )
        );
    }

    private function createCustomUrlAliasInNonPrioritizedLanguage(Location $location): URLAlias
    {
        $this->createLanguage(self::NON_PRIORITIZED_LANGUAGE_CODE, 'Norwegian');

        return $this->getURLAliasService()->createUrlAlias(
            $location,
            '/ibx-11423/norwegian-custom-alias',
            self::NON_PRIORITIZED_LANGUAGE_CODE,
            false,
            false
        );
    }

    /**
     * Lists custom aliases in all languages, regardless of the prioritized languages.
     *
     * @return list<string>
     */
    private function getCustomAliasIds(Location $location): array
    {
        $aliases = $this->getURLAliasService()->listLocationAliases($location, true, null, true);

        return array_values(array_map(
            static fn (URLAlias $alias): string => $alias->id,
            is_array($aliases) ? $aliases : iterator_to_array($aliases)
        ));
    }

    private function createLanguage(
        string $languageCode,
        string $name
    ): void {
        $languageService = $this->getIbexaTestCore()->getLanguageService();

        $languageCreateStruct = $languageService->newLanguageCreateStruct();
        $languageCreateStruct->languageCode = $languageCode;
        $languageCreateStruct->name = $name;

        $languageService->createLanguage($languageCreateStruct);
    }

    private function getURLAliasService(): URLAliasService
    {
        return $this->getIbexaTestCore()->getServiceByClassName(URLAliasService::class);
    }
}
