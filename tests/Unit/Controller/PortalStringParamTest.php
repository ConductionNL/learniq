<?php

/**
 * Learniq PortalStringParam unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/certification/spec.md#requirement-the-verification-link-opens-a-page-that-says-in-words-what-was-checked
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\PortalStringParam;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Portal request parameters read as trimmed strings; anything else reads as empty.
 */
class PortalStringParamTest extends TestCase
{
    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function params(): array
    {
        return [
            'trimmed string' => ['  abc  ', 'abc'],
            'plain string'   => ['abc', 'abc'],
            'null'           => [null, ''],
            'array'          => [['a'], ''],
            'integer'        => [5, ''],
        ];
    }//end params()

    #[DataProvider('params')]
    public function testStringParam(mixed $raw, string $expected): void
    {
        $request = $this->createMock(IRequest::class);
        $request->method('getParam')->with('name')->willReturn($raw);

        $reader = new class ($request) {
            use PortalStringParam;

            public function __construct(private IRequest $request)
            {
            }

            public function read(string $name): string
            {
                return $this->stringParam($name);
            }
        };

        $this->assertSame($expected, $reader->read('name'));
    }//end testStringParam()
}//end class
