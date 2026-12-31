<?php

/**
 * Learniq ExampleSetAnswer unit tests.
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
 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-removes-a-loaded-example-set-through-openregisters-import-jobs
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\ExampleSetAnswer;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;

/**
 * What an example-set import or removal answers the wizard, with the decision it records.
 */
final class ExampleSetAnswerTest extends TestCase {

	/**
	 * A successful load answers the wizard and records the decision it names.
	 *
	 * @return void
	 */
	public function testAnAnswerCarriesTheResponseAndTheDecisionToRecord(): void {
		$response = new JSONResponse(data: ['imported' => 3], statusCode: Http::STATUS_OK);

		$answer = new ExampleSetAnswer(response: $response, decided: 'installed');

		self::assertSame(expected: $response, actual: $answer->response);
		self::assertSame(expected: ['imported' => 3], actual: $answer->response->getData());
		self::assertSame(expected: 'installed', actual: $answer->decided);
	}//end testAnAnswerCarriesTheResponseAndTheDecisionToRecord()

	/**
	 * A failed import answers the wizard with its error and records nothing.
	 *
	 * @return void
	 */
	public function testAFailedImportRecordsNoDecision(): void {
		$failed = new JSONResponse(data: ['error' => 'boom'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		$answer = new ExampleSetAnswer(response: $failed, decided: null);

		self::assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $answer->response->getStatus());
		self::assertNull(actual: $answer->decided);
	}//end testAFailedImportRecordsNoDecision()
}//end class
