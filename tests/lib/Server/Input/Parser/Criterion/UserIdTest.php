<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\Rest\Server\Input\Parser\Criterion;

use Ibexa\Contracts\Core\Repository\Values\Content\Query\Criterion\UserId as UserIdCriterion;
use Ibexa\Contracts\Rest\Exceptions\Parser as ParserException;
use Ibexa\Rest\Server\Input\Parser\Criterion\UserId as UserIdParser;
use Ibexa\Tests\Rest\Server\Input\Parser\BaseTest;

final class UserIdTest extends BaseTest
{
    /**
     * @dataProvider provideValidData
     *
     * @param int|string|int[] $value
     * @param int[] $expectedValue
     */
    public function testParse(
        $value,
        array $expectedValue
    ): void {
        $actual = $this->getParser()->parse(
            ['UserIdCriterion' => $value],
            $this->getParsingDispatcherMock()
        );

        self::assertEquals(new UserIdCriterion($expectedValue), $actual);
    }

    /**
     * @return iterable<string, array{int|string|int[], int[]}>
     */
    public function provideValidData(): iterable
    {
        yield 'comma-separated string of User IDs' => [
            '10,14',
            [10, 14],
        ];

        yield 'single User ID as string' => [
            '10',
            [10],
        ];

        yield 'single User ID as integer' => [
            10,
            [10],
        ];

        yield 'array of User IDs as integers' => [
            [10, 14],
            [10, 14],
        ];
    }

    public function testParseThrowsParserExceptionOnMissingCriterion(): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Invalid <UserIdCriterion> format');

        $this->getParser()->parse(
            [/* Missing UserIdCriterion key */],
            $this->getParsingDispatcherMock()
        );
    }

    protected function internalGetParser(): UserIdParser
    {
        return new UserIdParser();
    }
}

class_alias(UserIdTest::class, 'EzSystems\EzPlatformRest\Tests\Server\Input\Parser\Criterion\UserIdTest');
