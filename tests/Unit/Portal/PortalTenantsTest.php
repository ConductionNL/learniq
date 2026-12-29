<?php

/**
 * The tenant of a portal organisation slug.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-identity/spec.md#requirement-the-institute-invites-a-companys-contact-person-as-its-employer
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalTenants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins the slug lookup: trimmed, cached per request, null for every organisation that cannot stand for a tenant.
 */
#[CoversClass(PortalTenants::class)]
class PortalTenantsTest extends TestCase {

	/**
	 * The container double.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface $container;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->container = $this->createMock(ContainerInterface::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * An OpenRegister mapper double that answers findBySlug with the given organisation.
	 *
	 * @param mixed $organisation What findBySlug returns
	 *
	 * @return object
	 */
	private function mapperAnswering(mixed $organisation): object {
		return new class ($organisation) {
			/**
			 * The number of lookups made.
			 *
			 * @var integer
			 */
			public int $calls = 0;

			/**
			 * Constructor.
			 *
			 * @param mixed $organisation What findBySlug returns.
			 */
			public function __construct(private readonly mixed $organisation) {
			}

			/**
			 * Find an organisation by slug.
			 *
			 * @param string $slug The slug.
			 *
			 * @return mixed
			 */
			public function findBySlug(string $slug): mixed {
				$this->calls++;
				return $this->organisation;
			}
		};
	}//end mapperAnswering()

	/**
	 * An organisation entity with the given slug and uuid.
	 *
	 * @param string $slug The slug
	 * @param string $uuid The uuid
	 *
	 * @return object
	 */
	private function organisation(string $slug, string $uuid): object {
		return new class ($slug, $uuid) {
			/**
			 * Constructor.
			 *
			 * @param string $slug The slug.
			 * @param string $uuid The uuid.
			 */
			public function __construct(private readonly string $slug, private readonly string $uuid) {
			}

			/**
			 * The slug.
			 *
			 * @return string
			 */
			public function getSlug(): string {
				return $this->slug;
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
	}//end organisation()

	/**
	 * The subject, with OpenRegister's mapper answering as given.
	 *
	 * @param object $mapper The mapper double
	 *
	 * @return PortalTenants
	 */
	private function subject(object $mapper): PortalTenants {
		$this->container->method('get')->with(PortalTenants::ORGANISATION_MAPPER)->willReturn($mapper);

		return new PortalTenants($this->container, $this->logger);
	}//end subject()

	/**
	 * A known slug gives its tenant, trimmed, and a second ask does not look again.
	 *
	 * @return void
	 */
	public function testKnownSlugGivesItsTenantAndIsCached(): void {
		$mapper  = $this->mapperAnswering($this->organisation('acme', 'uuid-1'));
		$subject = $this->subject($mapper);

		$tenant = $subject->bySlug(' acme ');

		$this->assertSame(expected: 'acme', actual: $tenant?->slug);
		$this->assertSame(expected: 'uuid-1', actual: $tenant?->uuid);
		$this->assertSame(expected: $tenant, actual: $subject->bySlug('acme'));
		$this->assertSame(expected: 1, actual: $mapper->calls);
	}//end testKnownSlugGivesItsTenantAndIsCached()

	/**
	 * An empty slug is null and never reaches OpenRegister.
	 *
	 * @return void
	 */
	public function testEmptySlugIsNullWithoutALookup(): void {
		$this->container->expects($this->never())->method('get');

		$this->assertNull((new PortalTenants($this->container, $this->logger))->bySlug('   '));
	}//end testEmptySlugIsNullWithoutALookup()

	/**
	 * Organisations that cannot stand for the slug read as null: not an object, no uuid, another slug, no accessors.
	 *
	 * @return void
	 */
	public function testOrganisationsThatCannotBeTheTenantAreNull(): void {
		$this->assertNull($this->subject($this->mapperAnswering(null))->bySlug('acme'));

		$this->setUp();
		$this->assertNull($this->subject($this->mapperAnswering($this->organisation('acme', ' ')))->bySlug('acme'));

		$this->setUp();
		$this->assertNull($this->subject($this->mapperAnswering($this->organisation('other', 'uuid-2')))->bySlug('acme'));

		$this->setUp();
		$this->assertNull($this->subject($this->mapperAnswering(new \stdClass()))->bySlug('acme'));
	}//end testOrganisationsThatCannotBeTheTenantAreNull()

	/**
	 * When OpenRegister cannot answer the slug is null, the reason is logged, and the failure is remembered for the request.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsNullLoggedAndRemembered(): void {
		$this->container->expects($this->once())->method('get')->willThrowException(new RuntimeException('not installed'));
		$this->logger->expects($this->once())->method('info')->with(
			$this->stringContains('No organisation for slug'),
			['slug' => 'acme', 'msg' => 'not installed']
		);
		$subject = new PortalTenants($this->container, $this->logger);

		$this->assertNull($subject->bySlug('acme'));
		$this->assertNull($subject->bySlug('acme'));
	}//end testAFailingLookupIsNullLoggedAndRemembered()
}//end class
