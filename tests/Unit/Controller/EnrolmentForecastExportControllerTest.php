<?php

/**
 * Tests for the enrolment forecast CSV export.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\EnrolmentForecastController;
use OCA\Learniq\Controller\EnrolmentForecastExportController;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCA\Learniq\Service\ActionAuthService;
use OCA\Learniq\Service\CallerActions;
use OCA\Learniq\Service\EnrolmentForecastMatrix;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The stored forecast of a scenario downloaded as CSV.
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */
class EnrolmentForecastExportControllerTest extends TestCase {

	/**
	 * The controller over a scenario with one rate and one intake row.
	 *
	 * @param bool $allowed  Whether the caller holds the forecast action.
	 * @param bool $signedIn Whether a user is signed in.
	 *
	 * @return EnrolmentForecastExportController
	 */
	private function controller(bool $allowed=true, bool $signedIn=true): EnrolmentForecastExportController {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $this->createMock(IUser::class) : null);
		$auth = $this->createMock(ActionAuthService::class);
		$call = $auth->method('requireAction')->with($this->anything(), EnrolmentForecastController::ACTION);
		if ($allowed === false) {
			$call->willThrowException(new OCSForbiddenException('Not allowed.'));
		}

		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturnCallback(
			static fn ($id) => match ($id) {
				'scenario-1' => OrEntityFactory::make(['id' => 'scenario-1', 'name' => 'Basis', 'rates' => [['programmeId' => 'p-havo', 'programmeYear' => 1, 'upRate' => 0.9, 'repeatRate' => 0.08, 'leaveRate' => 0.02]], 'intake' => [['programmeId' => 'p-gone', 'expected' => 120]], 'result' => ['targetYear' => '2027-2028', 'programmeYears' => [['programmeName' => 'havo', 'programmeYear' => 2, 'learners' => 118, 'groupsNeeded' => 4]], 'subjects' => []]], 'enrolment-forecast'),
				'p-havo' => OrEntityFactory::make(['id' => 'p-havo', 'name' => 'havo'], 'programme'),
				'p-gone', 'boom' => throw new RuntimeException('no access'),
				default => null,
			}
		);

		return new EnrolmentForecastExportController(
			request: $this->createMock(IRequest::class),
			caller: new CallerActions(userSession: $session, actionAuth: $auth),
			objectService: $objects,
			matrices: new EnrolmentForecastMatrix($this->createMock(IL10N::class))
		);
	}//end controller()

	/**
	 * The forecast downloads as CSV named after its target year.
	 *
	 * @return void
	 */
	public function testTheForecastDownloadsAsCsv(): void {
		$response = $this->controller()->export('scenario-1');

		self::assertInstanceOf(DataDownloadResponse::class, $response);
		$headers = (new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers'))->getValue($response);
		self::assertStringContainsString('enrolment-forecast-2027-2028.csv', $headers['Content-Disposition']);
		self::assertStringContainsString('"Basis","havo","2","","118","","4"', $response->render());
	}//end testTheForecastDownloadsAsCsv()

	/**
	 * An unknown scenario and a caller without the right get no file.
	 *
	 * @return void
	 */
	public function testTheExportRefuses(): void {
		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->export('nope')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->export('boom')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller(false)->export('scenario-1')->getStatus());
		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(true, false)->export('scenario-1')->getStatus());
	}//end testTheExportRefuses()
}//end class
