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
     * @param int|string $value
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
     * @return iterable<string, array{int|string, int[]}>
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

    /**
     * @dataProvider provideInvalidValues
     *
     * @param mixed $value
     */
    public function testParseThrowsParserExceptionOnInvalidValueType($value): void
    {
        $this->expectException(ParserException::class);
        $this->expectExceptionMessage('Invalid <UserIdCriterion> format');

        $this->getParser()->parse(
            ['UserIdCriterion' => $value],
            $this->getParsingDispatcherMock()
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public function provideInvalidValues(): iterable
    {
        yield 'array' => [[10, 14]];
        yield 'boolean' => [true];
        yield 'float' => [1.5];
        yield 'null' => [null];
    }

    protected function internalGetParser(): UserIdParser
    {
        return new UserIdParser();
    }
}
