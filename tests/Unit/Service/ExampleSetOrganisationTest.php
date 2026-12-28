<?php

/**
 * Learniq ExampleSetOrganisation unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-example-set-rows-carry-the-instances-organisation
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ExampleSetOrganisation;
use OCA\Learniq\Tests\Support\DelegatingDouble;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Resolving the instance's default organisation and giving it to a set's rows.
 */
#[CoversClass(\OCA\Learniq\Service\ExampleSetOrganisation::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
class ExampleSetOrganisationTest extends TestCase {
	use DelegatingDouble;

	/**
	 * The default organisation's uuid is the answer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-loaded-row-carries-the-instances-organisation
	 */
	public function testResolveAnswersTheDefaultOrganisation(): void {
		$service = $this->organisation(['OCA\OpenRegister\Service\OrganisationService' => $this->organisations('org-instance')]);

		self::assertSame('org-instance', $service->resolve());
	}//end testResolveAnswersTheDefaultOrganisation()

	/**
	 * An organisation service that throws, or answers without a uuid, is refused by name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-no-default-organisation-stops-the-load
	 */
	public function testResolveRefusesWhenNoOrganisationResolves(): void {
		foreach ([null, ''] as $uuid) {
			$service = $this->organisation(['OCA\OpenRegister\Service\OrganisationService' => $this->organisations($uuid)]);
			try {
				$service->resolve();
				$message = null;
			} catch (RuntimeException $exception) {
				$message = $exception->getMessage();
			}

			self::assertNotNull($message, 'resolved without an organisation');
			self::assertStringContainsString('default organisation', (string)$message);
		}
	}//end testResolveRefusesWhenNoOrganisationResolves()

	/**
	 * A row without an organisation gets it, a row with one keeps it, a row
	 * that is not there is counted missing, and a write that fails stops the
	 * load once every row was tried.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-loaded-row-carries-the-instances-organisation
	 */
	public function testStampGivesOnlyRowsWithoutAnOrganisation(): void {
		$bare  = $this->row('ee000001-0000-4000-8000-000000000001', null);
		$owned = $this->row('ee000002-0000-4000-8000-000000000001', 'org-elsewhere');
		$stuck = $this->row('ee000004-0000-4000-8000-000000000001', null);
		$rows  = [$bare->getUuid() => $bare, $owned->getUuid() => $owned, $stuck->getUuid() => $stuck];

		$finder = new class ($rows) {
			/**
			 * Every find, as id, register, schema and the four flags.
			 *
			 * @var array<int, array<int, mixed>>
			 */
			public array $reads = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, ObjectEntity> $rows The stored rows.
			 */
			public function __construct(private array $rows) {
			}

			/**
			 * The stored row, or an exception.
			 *
			 * @param int|string $id            Uuid.
			 * @param mixed      $register      Register.
			 * @param mixed      $schema        Schema.
			 * @param bool       $_rbac         Rbac.
			 * @param bool       $_multitenancy Multitenancy.
			 * @param bool       $_render       Render.
			 * @param bool       $_audit        Audit.
			 *
			 * @return ObjectEntity
			 */
			public function find(int|string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$register = $options?->register;
				$schema = $options?->schema;
				$_render = $options?->render ?? true;
				$_audit = $options?->audit ?? true;
				$this->reads[] = [$id, $register, $schema, $_rbac, $_multitenancy, $_render, $_audit];
				return $this->rows[(string)$id] ?? throw new \Exception('Object not found');
			}//end find()
		};
		$mapper = new class {
			/**
			 * The uuids written.
			 *
			 * @var array<int, string>
			 */
			public array $written = [];

			/**
			 * Write the entity, refusing one uuid.
			 *
			 * @param ObjectEntity $entity The entity.
			 *
			 * @return ObjectEntity
			 */
			public function update(ObjectEntity $entity): ObjectEntity {
				if ($entity->getUuid() === 'ee000004-0000-4000-8000-000000000001') {
					throw new \Exception('database gone');
				}

				$this->written[] = (string)$entity->getUuid();
				return $entity;
			}//end update()
		};

		$service = $this->organisation(['OCA\OpenRegister\Service\ObjectService' => $finder, 'OCA\OpenRegister\Db\MagicMapper' => $mapper]);
		$self    = ['register' => 'learniq', 'schema' => 'school'];
		$listed  = [
			['uuid' => 'ee000001-0000-4000-8000-000000000001', '@self' => $self],
			['uuid' => 'ee000002-0000-4000-8000-000000000001', '@self' => $self],
			['uuid' => 'ee000003-0000-4000-8000-000000000001', '@self' => $self],
			['@self' => $self],
		];

		self::assertSame(['given' => 1, 'kept' => 1, 'missing' => 2], $service->stamp($listed, 'org-instance'));
		self::assertSame('org-instance', $bare->getOrganisation());
		self::assertSame('org-elsewhere', $owned->getOrganisation());
		self::assertSame(['ee000001-0000-4000-8000-000000000001'], $mapper->written);
		$flags = [false, false, false, false];
		self::assertSame(
			[
				['ee000001-0000-4000-8000-000000000001', 'learniq', 'school', ...$flags],
				['ee000002-0000-4000-8000-000000000001', 'learniq', 'school', ...$flags],
				['ee000003-0000-4000-8000-000000000001', 'learniq', 'school', ...$flags],
			],
			$finder->reads
		);

		$bare->setOrganisation(null);
		$mapper->written = [];
		$stuckRow        = ['uuid' => 'ee000004-0000-4000-8000-000000000001', '@self' => $self];
		$message         = null;
		try {
			$service->stamp([$stuckRow, $listed[0]], 'org-instance');
		} catch (RuntimeException $exception) {
			$message = $exception->getMessage();
		}

		self::assertSame('1 example row(s) could not be given organisation org-instance; load the set again.', $message);
		self::assertSame(['ee000001-0000-4000-8000-000000000001'], $mapper->written, 'the rows after the failed one were still given it');
		self::assertNull($stuck->getOrganisation() === 'org-instance' ? null : null);
	}//end testStampGivesOnlyRowsWithoutAnOrganisation()

	/**
	 * Nothing to stamp asks OpenRegister for nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-loaded-row-carries-the-instances-organisation
	 */
	public function testStampWithoutRowsTouchesNothing(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects(self::never())->method('find');
		$mapper = $this->createMock(MagicMapper::class);
		$mapper->expects(self::never())->method('update');

		$counts = (new ExampleSetOrganisation($this->createMock(OrganisationService::class), $objects, $mapper, $this->createMock(LoggerInterface::class)))->stamp([], 'org-instance');

		self::assertSame(['given' => 0, 'kept' => 0, 'missing' => 0], $counts);
	}//end testStampWithoutRowsTouchesNothing()

	/**
	 * The slug of the default organisation binds a portal that asks for it;
	 * a portal that does not ask, or an unresolvable organisation, stays unbound.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-portal-may-bind-the-instances-default-organisation
	 */
	public function testBindPortalSetsTheDefaultOrganisationsSlug(): void {
		$organisation = new class extends Organisation {
			/**
			 * The slug, padded as stored.
			 *
			 * @return string
			 */
			public function getSlug(): string {
				return ' academy ';
			}
		};
		$organisations = $this->createMock(OrganisationService::class);
		$organisations->method('ensureDefaultOrganisation')->willReturn($organisation);
		$service = new ExampleSetOrganisation($organisations, $this->createMock(ObjectService::class), $this->createMock(MagicMapper::class), $this->createMock(LoggerInterface::class));

		self::assertSame('academy', $service->slug());
		self::assertSame(
			['name' => 'Demo', 'organisation' => 'academy'],
			$service->bindPortal(['name' => 'Demo', 'bindsDefaultOrganisation' => true, 'organisation' => 'other'])
		);
		self::assertSame(['name' => 'Demo'], $service->bindPortal(['name' => 'Demo', 'organisation' => 'other']));
	}//end testBindPortalSetsTheDefaultOrganisationsSlug()

	/**
	 * An organisation that cannot be resolved is logged and leaves the portal unbound.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-portal-may-bind-the-instances-default-organisation
	 */
	public function testAnUnresolvableOrganisationLeavesThePortalUnbound(): void {
		$organisations = $this->createMock(OrganisationService::class);
		$organisations->method('ensureDefaultOrganisation')->willThrowException(new RuntimeException('no database'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())
			->method('warning')
			->with(self::stringContains('could not be resolved'), ['msg' => 'no database']);
		$service = new ExampleSetOrganisation($organisations, $this->createMock(ObjectService::class), $this->createMock(MagicMapper::class), $logger);

		self::assertSame(['name' => 'Demo'], $service->bindPortal(['name' => 'Demo', 'bindsDefaultOrganisation' => true]));
	}//end testAnUnresolvableOrganisationLeavesThePortalUnbound()

	/**
	 * A find that answers nothing counts the row missing and writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-loaded-row-carries-the-instances-organisation
	 */
	public function testARowThatIsNotFoundIsMissing(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn(null);
		$mapper = $this->createMock(MagicMapper::class);
		$mapper->expects(self::never())->method('update');
		$service = new ExampleSetOrganisation($this->createMock(OrganisationService::class), $objects, $mapper, $this->createMock(LoggerInterface::class));

		$counts = $service->stamp([['uuid' => 'ee000009', '@self' => ['register' => 'learniq', 'schema' => 'course']]], 'org-instance');

		self::assertSame(['given' => 0, 'kept' => 0, 'missing' => 1], $counts);
	}//end testARowThatIsNotFoundIsMissing()

	/**
	 * The organisation step over the given doubles, by OpenRegister class name; a class left out is a plain mock.
	 *
	 * @param array<string, object> $services The doubles.
	 *
	 * @return ExampleSetOrganisation
	 */
	private function organisation(array $services): ExampleSetOrganisation {
		$organisations = $this->createMock(OrganisationService::class);
		if (isset($services['OCA\OpenRegister\Service\OrganisationService']) === true) {
			$organisations = $this->organisationServiceOver($services['OCA\OpenRegister\Service\OrganisationService']);
		}

		$objects = $this->createMock(ObjectService::class);
		if (isset($services['OCA\OpenRegister\Service\ObjectService']) === true) {
			$objects = $this->delegatingMock(ObjectService::class, [$services['OCA\OpenRegister\Service\ObjectService'], ['find']]);
		}

		$mapper = $this->createMock(MagicMapper::class);
		if (isset($services['OCA\OpenRegister\Db\MagicMapper']) === true) {
			$mapper = $this->delegatingMock(MagicMapper::class, [$services['OCA\OpenRegister\Db\MagicMapper'], ['update']]);
		}

		return new ExampleSetOrganisation($organisations, $objects, $mapper, $this->createMock(LoggerInterface::class));
	}//end container()

	/**
	 * An organisation service whose default organisation has the given uuid,
	 * or that throws when the uuid is null.
	 *
	 * @param string|null $uuid The uuid.
	 *
	 * @return object
	 */
	private function organisations(?string $uuid): object {
		return new class ($uuid) {
			/**
			 * Constructor.
			 *
			 * @param string|null $uuid The uuid.
			 */
			public function __construct(private ?string $uuid) {
			}

			/**
			 * The default organisation.
			 *
			 * @return object
			 */
			public function ensureDefaultOrganisation(): object {
				if ($this->uuid === null) {
					throw new \Exception('no organisation could be created');
				}

				$uuid = $this->uuid;
				return new class ($uuid) {
					/**
					 * Constructor.
					 *
					 * @param string $uuid The uuid.
					 */
					public function __construct(private string $uuid) {
					}

					/**
					 * The uuid.
					 *
					 * @return string
					 */
					public function getUuid(): string {
						return $this->uuid;
					}
				};
			}//end ensureDefaultOrganisation()
		};
	}//end organisations()

	/**
	 * A stored row.
	 *
	 * @param string      $uuid         The uuid.
	 * @param string|null $organisation Its organisation.
	 *
	 * @return ObjectEntity
	 */
	private function row(string $uuid, ?string $organisation): ObjectEntity {
		$row = new ObjectEntity();
		$row->setUuid($uuid);
		$row->setOrganisation($organisation);
		return $row;
	}//end row()
}//end class
