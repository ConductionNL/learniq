<?php

/**
 * Unit tests for PublicCredentialRead
 *
 * @category Test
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
 * @spec openspec/specs/certification/spec.md#requirement-anyone-checks-a-certificate-from-its-link-without-logging-in
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\PublicCredentialRead;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The credential read the public verify page runs as the system: found, absent or ambiguous.
 */
#[CoversClass(PublicCredentialRead::class)]
class PublicCredentialReadTest extends TestCase {

	/**
	 * A credential is read from the learniq register without RBAC or multitenancy and returned as data.
	 *
	 * @return void
	 */
	public function testFoundCredentialIsReturnedAsData(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('find')->with(
			'cred-1',
			$this->callback(static fn (ObjectFindOptions $options): bool => $options->register === 'learniq' && $options->schema === 'credential'),
			false,
			false
		)->willReturn(OrEntityFactory::make(['id' => 'cred-1', 'kind' => 'certificate'], 'credential'));

		$data = (new PublicCredentialRead($objects))->dataOrNull(id: 'cred-1');

		self::assertSame('cred-1', $data['id']);
		self::assertSame('certificate', $data['kind']);
	}//end testFoundCredentialIsReturnedAsData()

	/**
	 * An unknown id and an ambiguous id both read as no credential, and so does an empty result.
	 *
	 * @return void
	 */
	public function testAbsentOrAmbiguousCredentialIsNull(): void {
		$missing = $this->createMock(ObjectService::class);
		$missing->method('find')->willThrowException(new DoesNotExistException('gone'));
		self::assertNull((new PublicCredentialRead($missing))->dataOrNull(id: 'x'));

		$ambiguous = $this->createMock(ObjectService::class);
		$ambiguous->method('find')->willThrowException(new MultipleObjectsReturnedException('two'));
		self::assertNull((new PublicCredentialRead($ambiguous))->dataOrNull(id: 'x'));

		$empty = $this->createMock(ObjectService::class);
		$empty->method('find')->willReturn(null);
		self::assertNull((new PublicCredentialRead($empty))->dataOrNull(id: 'x'));
	}//end testAbsentOrAmbiguousCredentialIsNull()
}//end class
