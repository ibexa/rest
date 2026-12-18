<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */

namespace Ibexa\Rest\Server\Controller;

use Ibexa\Contracts\Core\Repository\Exceptions\InvalidArgumentException;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\URLAliasService;
use Ibexa\Rest\Message;
use Ibexa\Rest\Server\Controller as RestController;
use Ibexa\Rest\Server\Exceptions\ForbiddenException;
use Ibexa\Rest\Server\Values;
use Ibexa\Rest\Server\Values\CreatedURLAlias;
use Ibexa\Rest\Server\Values\NoContent;
use Ibexa\Rest\Server\Values\URLAliasRefList;
use JMS\TranslationBundle\Annotation\Ignore;
use Symfony\Component\HttpFoundation\Request;

/**
 * URLAlias controller.
 */
class URLAlias extends RestController
{
    /**
     * URLAlias service.
     *
     * @var URLAliasService
     */
    protected $urlAliasService;

    /**
     * Location service.
     *
     * @var LocationService
     */
    protected $locationService;

    /**
     * Construct controller.
     *
     * @param URLAliasService $urlAliasService
     * @param LocationService $locationService
     */
    public function __construct(
        URLAliasService $urlAliasService,
        LocationService $locationService
    ) {
        $this->urlAliasService = $urlAliasService;
        $this->locationService = $locationService;
    }

    /**
     * Returns the URL alias with the given ID.
     *
     * @param $urlAliasId
     *
     * @return \Ibexa\Contracts\Core\Repository\Values\Content\URLAlias
     */
    public function loadURLAlias($urlAliasId)
    {
        return $this->urlAliasService->load($urlAliasId);
    }

    /**
     * Returns the list of global URL aliases.
     *
     * @return URLAliasRefList
     */
    public function listGlobalURLAliases()
    {
        return new URLAliasRefList(
            $this->urlAliasService->listGlobalAliases(),
            $this->router->generate('ibexa.rest.list_global_url_aliases')
        );
    }

    /**
     * Returns the list of URL aliases for a location.
     *
     * @param $locationPath
     *
     * @return URLAliasRefList
     */
    public function listLocationURLAliases(
        $locationPath,
        Request $request
    ) {
        $locationPathParts = explode('/', $locationPath);

        $location = $this->locationService->loadLocation(
            array_pop($locationPathParts)
        );

        $custom = !($request->query->has('custom') && $request->query->get('custom') === 'false');

        return new Values\CachedValue(
            new URLAliasRefList(
                $this->urlAliasService->listLocationAliases(
                    $location,
                    $custom,
                    null,
                    // Custom aliases are listed in all languages, so they can be found and deleted
                    $custom ? true : null
                ),
                $request->getPathInfo()
            ),
            ['locationId' => $location->id]
        );
    }

    /**
     * Creates a new URL alias.
     *
     * @throws ForbiddenException
     *
     * @return CreatedURLAlias
     */
    public function createURLAlias(Request $request)
    {
        $urlAliasCreate = $this->inputDispatcher->parse(
            new Message(
                ['Content-Type' => $request->headers->get('Content-Type')],
                $request->getContent()
            )
        );

        if ($urlAliasCreate['_type'] === 'LOCATION') {
            $locationPathParts = explode(
                '/',
                $this->requestParser->parseHref($urlAliasCreate['location']['_href'], 'locationPath')
            );

            $location = $this->locationService->loadLocation(
                array_pop($locationPathParts)
            );

            try {
                $createdURLAlias = $this->urlAliasService->createUrlAlias(
                    $location,
                    $urlAliasCreate['path'],
                    $urlAliasCreate['languageCode'],
                    $urlAliasCreate['forward'],
                    $urlAliasCreate['alwaysAvailable']
                );
            } catch (InvalidArgumentException $e) {
                throw new ForbiddenException(/** @Ignore */ $e->getMessage());
            }
        } else {
            try {
                $createdURLAlias = $this->urlAliasService->createGlobalUrlAlias(
                    $urlAliasCreate['resource'],
                    $urlAliasCreate['path'],
                    $urlAliasCreate['languageCode'],
                    $urlAliasCreate['forward'],
                    $urlAliasCreate['alwaysAvailable']
                );
            } catch (InvalidArgumentException $e) {
                throw new ForbiddenException(/** @Ignore */ $e->getMessage());
            }
        }

        return new CreatedURLAlias(
            [
                'urlAlias' => $createdURLAlias,
            ]
        );
    }

    /**
     * The given URL alias is deleted.
     *
     * @param $urlAliasId
     *
     * @return NoContent
     */
    public function deleteURLAlias($urlAliasId)
    {
        $this->urlAliasService->removeAliases(
            [
                $this->urlAliasService->load($urlAliasId, true),
            ]
        );

        return new NoContent();
    }
}

class_alias(URLAlias::class, 'EzSystems\EzPlatformRest\Server\Controller\URLAlias');
