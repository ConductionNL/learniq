<?php

/**
 * Learniq AcceptHeader unit tests.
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

use OCA\Learniq\Controller\AcceptHeader;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A browser asking for HTML gets the page; an API client asking for JSON does not.
 */
class AcceptHeaderTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function headers(): array
    {
        return [
            'browser'            => ['text/html,application/xhtml+xml;q=0.9', true],
            'upper case html'    => ['TEXT/HTML', true],
            'json only'          => ['application/json', false],
            'html and json'      => ['text/html, application/json', false],
            'wildcard'           => ['*/*', false],
            'empty'              => ['', false],
        ];
    }//end headers()

    #[DataProvider('headers')]
    public function testWantsPage(string $accept, bool $expected): void
    {
        $request = $this->createMock(IRequest::class);
        $request->method('getHeader')->with('Accept')->willReturn($accept);

        $this->assertSame($expected, (new AcceptHeader())->wantsPage($request));
    }//end testWantsPage()
}//end class
