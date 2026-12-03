<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\Bundle\Rest\EventListener;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\HttpKernelInterface;

abstract class EventListenerTestCase extends TestCase
{
    protected bool $isRestRequest = true;

    protected int $requestType = HttpKernelInterface::MAIN_REQUEST;

    protected bool $enableCsrfProtection = true;

    /**
     * @param array<mixed> $expectedEventTypes
     */
    #[DataProvider('provideExpectedSubscribedEventTypes')]
    public function testGetSubscribedEvents(array $expectedEventTypes): void
    {
        $eventListener = $this->getEventListener();

        $supportedEvents = $eventListener::getSubscribedEvents();
        $supportedEventTypes = array_keys($supportedEvents);
        sort($supportedEventTypes);
        sort($expectedEventTypes);

        self::assertEquals($expectedEventTypes, $supportedEventTypes);

        // Check that referenced methods exist
        foreach ($supportedEvents as $params) {
            $methods = match (true) {
                is_string($params) => [$params],
                is_string($params[0]) => [$params[0]],
                default => array_column($params, 0),
            };
            foreach ($methods as $method) {
                self::assertTrue(method_exists($eventListener, $method));
            }
        }
    }

    abstract protected function getEventListener(?bool $csrfEnabled = null): EventSubscriberInterface;

    /**
     * Returns an array with the events the listener should be subscribed to.
     *
     * @return array<mixed>
     */
    abstract public static function provideExpectedSubscribedEventTypes(): array;
}
