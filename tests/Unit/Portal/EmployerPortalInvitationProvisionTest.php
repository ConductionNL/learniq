<?php

/**
 * Learniq EmployerPortalInvitation provisioning tests
 *
 * Pins how portaliq's refusals and failures while provisioning the account
 * and writing its claims are answered.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-identity/spec.md#requirement-the-institute-invites-a-companys-contact-person-as-its-employer
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\EmployerPortalInvitation;
use OCA\Learniq\Portal\PortalTenant;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

require_once __DIR__.'/EmployerSitePagesTest.php';

/**
 * A claim event portaliq refuses.
 */
class RefusedEmployerClaimEvent extends Event {

	/**
	 * Constructor.
	 *
	 * @param string $appId      The asking app.
	 * @param string $subjectRef The account.
	 * @param string $claimName  The claim.
	 * @param string $value      Its value.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly string $subjectRef,
		public readonly string $claimName,
		public readonly string $value,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Always refused.
	 *
	 * @return string
	 */
	public function getResult(): string {
		return 'refused';
	}//end getResult()
}//end class

/**
 * Provisioning and claims of EmployerPortalInvitation.
 */
#[CoversClass(\OCA\Learniq\Portal\EmployerPortalInvitation::class)]
#[UsesClass(\OCA\Learniq\Portal\PortalTenant::class)]
#[UsesClass(\OCA\Learniq\AppInfo\OpenRegisterAutoloader::class)]
class EmployerPortalInvitationProvisionTest extends TestCase {

	/**
	 * Warnings logged.
	 *
	 * @var list<string>
	 */
	private array $warnings = [];

	/**
	 * Claim names dispatched.
	 *
	 * @var list<string>
	 */
	private array $claims = [];

	/**
	 * An invitation over one active company.
	 *
	 * @param callable(object): void $onDispatch What the dispatcher does with each event.
	 * @param string                 $provision  The provision event class.
	 * @param string                 $claim      The claim event class.
	 *
	 * @return EmployerPortalInvitation
	 */
	private function invitation(callable $onDispatch, string $provision=FakeEmployerProvisionEvent::class, string $claim=FakeEmployerClaimEvent::class): EmployerPortalInvitation {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturn(
			[['id' => 'co-1', 'name' => 'Eigen BV', 'contactEmail' => 'linda@eigen.example', 'locationId' => ' loc-1 ', '@self' => ['organisation' => 'uuid-a']]]
		);
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (object $event) use ($onDispatch): void {
				if ($event instanceof FakeEmployerClaimEvent || $event instanceof RefusedEmployerClaimEvent) {
					$this->claims[] = $event->claimName;
				}

				$onDispatch($event);
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context): void {
				$this->warnings[] = strtr($message, ['{ref}' => (string)$context['ref'], '{msg}' => $context['msg']]);
			}
		);

		return new EmployerPortalInvitation(
			objectService: $objects,
			dispatcher: $dispatcher,
			logger: $logger,
			provisionEventClass: $provision,
			claimEventClass: $claim
		);
	}//end invitation()

	/**
	 * The caller's own portal organisation.
	 *
	 * @return PortalTenant
	 */
	private static function tenant(): PortalTenant {
		return new PortalTenant(slug: 'org', uuid: 'uuid-a');
	}//end tenant()

	/**
	 * Without portaliq's event classes the portal is unavailable and nothing is dispatched.
	 *
	 * @return void
	 */
	public function testMissingEventClassesMeanThePortalIsUnavailable(): void {
		$dispatched = 0;
		$count      = function () use (&$dispatched): void {
			$dispatched++;
		};

		self::assertSame(
			['status' => 'refused', 'reason' => 'portal-unavailable'],
			$this->invitation(onDispatch: $count, provision: 'OCA\Portaliq\Missing\Provision')->inviteAsCaller(organisationRef: 'co-1', tenant: self::tenant())
		);
		self::assertSame(
			['status' => 'refused', 'reason' => 'portal-unavailable'],
			$this->invitation(onDispatch: $count, claim: 'OCA\Portaliq\Missing\Claim')->inviteAsCaller(organisationRef: 'co-1', tenant: self::tenant())
		);
		self::assertSame(0, $dispatched);
	}//end testMissingEventClassesMeanThePortalIsUnavailable()

	/**
	 * An account portaliq does not provision is refused before any claim is written.
	 *
	 * @return void
	 */
	public function testAnUnprovisionedAccountIsRefused(): void {
		$invitation = $this->invitation(
			onDispatch: static function (object $event): void {
				if ($event instanceof FakeEmployerProvisionEvent) {
					$event->subjectRef = '';
				}
			}
		);

		self::assertSame(['status' => 'refused', 'reason' => 'provision-refused'], $invitation->inviteAsCaller(organisationRef: 'co-1', tenant: self::tenant()));
		self::assertSame([], $this->claims);
	}//end testAnUnprovisionedAccountIsRefused()

	/**
	 * A refused claim stops at the first claim.
	 *
	 * @return void
	 */
	public function testARefusedClaimIsRefused(): void {
		$invitation = $this->invitation(onDispatch: static function (object $event): void {
		}, claim: RefusedEmployerClaimEvent::class);

		self::assertSame(['status' => 'refused', 'reason' => 'claim-refused'], $invitation->inviteAsCaller(organisationRef: 'co-1', tenant: self::tenant()));
		self::assertSame(['organisationRef'], $this->claims);
	}//end testARefusedClaimIsRefused()

	/**
	 * Every claim is written when portaliq accepts them, the location included.
	 *
	 * @return void
	 */
	public function testAllClaimsAreWritten(): void {
		$invitation = $this->invitation(onDispatch: static function (object $event): void {
		});

		self::assertSame(['status' => 'invited', 'subjectRef' => 'linda-account'], $invitation->inviteAsCaller(organisationRef: 'co-1', tenant: self::tenant()));
		self::assertCount(3, $this->claims);
		self::assertSame('organisationName', $this->claims[1]);
	}//end testAllClaimsAreWritten()

	/**
	 * A failing dispatch is logged and answered as the portal being unavailable.
	 *
	 * @return void
	 */
	public function testAFailingDispatchIsLogged(): void {
		$invitation = $this->invitation(
			onDispatch: static function (object $event): void {
				throw new RuntimeException('portaliq down');
			}
		);

		self::assertSame(['status' => 'refused', 'reason' => 'portal-unavailable'], $invitation->inviteAsCaller(organisationRef: 'co-1', tenant: self::tenant()));
		self::assertSame(['[EmployerPortalInvitation] Could not invite company co-1: portaliq down'], $this->warnings);
	}//end testAFailingDispatchIsLogged()

	/**
	 * With the caller's rights an empty ref is never read and answers like an unknown company.
	 *
	 * @return void
	 */
	public function testTheCallerPathNeverReadsAnEmptyRef(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('findAll');
		$invitation = new EmployerPortalInvitation(
			objectService: $objects,
			dispatcher: $this->createMock(IEventDispatcher::class),
			logger: $this->createMock(LoggerInterface::class),
			provisionEventClass: FakeEmployerProvisionEvent::class,
			claimEventClass: FakeEmployerClaimEvent::class
		);

		self::assertSame(['status' => 'refused', 'reason' => 'company-unknown'], $invitation->inviteAsCaller(organisationRef: '  ', tenant: self::tenant()));
	}//end testTheCallerPathNeverReadsAnEmptyRef()
}//end class
