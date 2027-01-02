<?php

/**
 * Tests for the enrolment forecast matrix endpoints.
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
use OCA\Learniq\Controller\EnrolmentForecastMatrixController;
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
 * The rates and intake of a scenario read as a matrix and edited per cell.
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */
class EnrolmentForecastMatrixControllerTest extends TestCase {

	/** @var list<array<string, mixed>> */
	private array $saves = [];

	/**
	 * The controller over a scenario with one rate and one intake row.
	 *
	 * @param bool $allowed  Whether the caller holds the forecast action.
	 * @param bool $signedIn Whether a user is signed in.
	 * @param array<string, mixed> $params The request parameters of a cell edit.
	 *
	 * @return EnrolmentForecastMatrixController
	 */
	private function controller(bool $allowed=true, bool $signedIn=true, array $params=[]): EnrolmentForecastMatrixController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default=null): mixed => $params[$key] ?? $default);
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
				'scenario-1' => OrEntityFactory::make(['id' => 'scenario-1', 'name' => 'Basis', 'rates' => [['programmeId' => 'p-havo', 'programmeYear' => 1, 'upRate' => 0.9, 'repeatRate' => 0.08, 'leaveRate' => 0.02]], 'intake' => [['programmeId' => 'p-gone', 'expected' => 120]]], 'enrolment-forecast'),
				'p-havo' => OrEntityFactory::make(['id' => 'p-havo', 'name' => 'havo'], 'programme'),
				'p-gone', 'boom' => throw new RuntimeException('no access'),
				default => null,
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function ($object) {
				$this->saves[] = $object;
				return OrEntityFactory::make($object, 'enrolment-forecast');
			}
		);

		return new EnrolmentForecastMatrixController(
			request: $request,
			caller: new CallerActions(userSession: $session, actionAuth: $auth),
			objectService: $objects,
			matrices: new EnrolmentForecastMatrix($this->createMock(IL10N::class))
		);
	}//end controller()

	/**
	 * The rates come back as a matrix labelled with the programme name.
	 *
	 * @return void
	 */
	public function testTheRatesAreReadAsAMatrix(): void {
		$response = $this->controller()->matrix('rates', 'scenario-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame([['id' => 'scenario-1:0', 'label' => 'havo 1']], $response->getData()['rows']);
		self::assertSame(0.08, $response->getData()['cells']['scenario-1:0']['repeatRate']);
	}//end testTheRatesAreReadAsAMatrix()

	/**
	 * A programme the caller cannot read shows its id instead of failing the matrix.
	 *
	 * @return void
	 */
	public function testAnUnreadableProgrammeShowsItsId(): void {
		$response = $this->controller()->matrix('intake', 'scenario-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame('p-gone', $response->getData()['rows'][0]['label']);
	}//end testAnUnreadableProgrammeShowsItsId()

	/**
	 * The stored forecast is served through the same endpoint.
	 *
	 * @return void
	 */
	public function testTheStoredForecastIsServed(): void {
		$response = $this->controller()->matrix('years', 'scenario-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame([], $response->getData()['rows'], 'the scenario was never computed');
		self::assertCount(2, $response->getData()['columns']);
	}//end testTheStoredForecastIsServed()

	/**
	 * A cell edit is stored in the scenario and the stored value answered.
	 *
	 * @return void
	 */
	public function testACellEditIsStored(): void {
		$response = $this->controller(params: ['row' => 'scenario-1:0', 'column' => 'expected', 'value' => '140'])->saveCell('intake');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['value' => 140], $response->getData());
		self::assertSame(140, $this->saves[0]['intake'][0]['expected']);
		self::assertSame('Basis', $this->saves[0]['name']);
	}//end testACellEditIsStored()

	/**
	 * A refused edit, an unknown scenario and a caller without the right store nothing.
	 *
	 * @return void
	 */
	public function testTheEndpointsRefuse(): void {
		$refused = $this->controller(params: ['row' => 'scenario-1:0', 'column' => 'upRate', 'value' => '1.5'])->saveCell('rates');
		self::assertSame(Http::STATUS_BAD_REQUEST, $refused->getStatus());
		self::assertSame('A rate is a share from 0 to 1.', $refused->getData()['error']);
		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller(params: ['row' => 'nope:0', 'column' => 'upRate', 'value' => '0.5'])->saveCell('rates')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->matrix('rates', 'boom')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller(params: ['row' => 'no-separator', 'column' => 'upRate', 'value' => '0.5'])->saveCell('rates')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller(false, params: ['row' => 'scenario-1:0', 'column' => 'upRate', 'value' => '0.5'])->saveCell('rates')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller(false)->matrix('rates', 'scenario-1')->getStatus());
		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(true, false)->matrix('rates', 'scenario-1')->getStatus());
		self::assertSame([], $this->saves);
	}//end testTheEndpointsRefuse()
}//end class
