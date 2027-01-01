<?php

/**
 * Unit tests for AccessibilityStatementController.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/declarative-pages/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\AccessibilityStatementController;
use OCA\Learniq\Kernel\Contracts\ConformanceEvidenceInterface;
use OCA\Learniq\Kernel\Contracts\DashboardRoleServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The statement read adds the reader's record right to the public evidence.
 */
class AccessibilityStatementControllerTest extends TestCase {

	/**
	 * A controller over the given evidence service, for a user with the given role (null: signed out).
	 *
	 * @param ConformanceEvidenceInterface $evidence The evidence service.
	 * @param string|null $role The reader's primary role, or null for no user.
	 *
	 * @return AccessibilityStatementController
	 */
	private function controller(ConformanceEvidenceInterface $evidence, ?string $role): AccessibilityStatementController {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($role === null ? null : $this->createMock(IUser::class));
		$roles = $this->createMock(DashboardRoleServiceInterface::class);
		$roles->method('resolvePrimaryRole')->willReturn((string) $role);
		return new AccessibilityStatementController(
			$this->createMock(IRequest::class),
			$session,
			$evidence,
			$roles,
			$this->createMock(LoggerInterface::class),
		);
	}

	/**
	 * An evidence service with one published statement and two criteria.
	 *
	 * @return ConformanceEvidenceInterface
	 */
	private function evidence(): ConformanceEvidenceInterface {
		$evidence = $this->createMock(ConformanceEvidenceInterface::class);
		$evidence->method('publishedStatement')->with(null)->willReturn(['id' => 's1']);
		$evidence->method('forStatement')->with(['id' => 's1'])->willReturn([
			'statement'   => ['id' => 's1', 'status' => 'partially-compliant'],
			'criteria'    => [
				['criterion' => '1.1.1', 'result' => 'pass'],
				['criterion' => '2.4.7', 'result' => 'fail'],
			],
			'limitations' => [['id' => 'l1']],
		]);
		return $evidence;
	}

	/**
	 * A compliance officer and an admin may record on every criterion row.
	 *
	 * @return void
	 */
	public function testARecorderMayRecordOnEveryRow(): void {
		foreach (['compliance-officer', 'admin'] as $role) {
			$data = $this->controller($this->evidence(), $role)->show()->getData();
			$this->assertSame(['record' => true], $data['may']);
			$this->assertSame([true, true], array_column($data['criteria'], 'mayRecord'));
			$this->assertSame('fail', $data['criteria'][1]['result']);
			$this->assertSame([['id' => 'l1']], $data['limitations']);
		}
	}

	/**
	 * Any other role reads the same table without the record right.
	 *
	 * @return void
	 */
	public function testAnotherRoleReadsWithoutTheRecordRight(): void {
		$response = $this->controller($this->evidence(), 'student')->show();
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		$this->assertSame(['record' => false], $data['may']);
		$this->assertSame([false, false], array_column($data['criteria'], 'mayRecord'));
		$this->assertSame('partially-compliant', $data['statement']['status']);
	}

	/**
	 * A signed-out caller gets 401 and the evidence is not read.
	 *
	 * @return void
	 */
	public function testASignedOutCallerIsRefused(): void {
		$evidence = $this->createMock(ConformanceEvidenceInterface::class);
		$evidence->expects($this->never())->method('publishedStatement');
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller($evidence, null)->show()->getStatus());
	}

	/**
	 * No published statement is an empty table, not an error; a failing read answers 503.
	 *
	 * @return void
	 */
	public function testNoStatementAndAFailingRead(): void {
		$none = $this->createMock(ConformanceEvidenceInterface::class);
		$none->method('publishedStatement')->willReturn(null);
		$none->expects($this->never())->method('forStatement');
		$response = $this->controller($none, 'admin')->show();
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['statement' => null, 'summary' => null, 'criteria' => [], 'limitations' => [], 'may' => ['record' => true]],
			$response->getData()
		);

		$failing = $this->createMock(ConformanceEvidenceInterface::class);
		$failing->method('publishedStatement')->willThrowException(new RuntimeException('down'));
		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $this->controller($failing, 'admin')->show()->getStatus());
	}
}
