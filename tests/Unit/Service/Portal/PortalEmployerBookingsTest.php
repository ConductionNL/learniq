<?php

/**
 * An employer books places, names a participant and supplies a birth date,
 * only ever for her own company.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\EmployerBookingProjection;
use OCA\Learniq\Service\Portal\PortalEmployerBookings;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * PortalEmployerBookings over a store that behaves like OpenRegister.
 */
class PortalEmployerBookingsTest extends TestCase {

	private const COMPANY = 'co-jansen';

	private const OTHER = 'co-other';

	private const TENANT = '00000000-0000-4000-8000-000000000000';

	private RegisterFaithfulStore $store;

	/**
	 * The service over a store with Jansen, another company, an exam edition with one session and three people.
	 *
	 * @return PortalEmployerBookings
	 */
	private function bookings(): PortalEmployerBookings {
		$this->store = new RegisterFaithfulStore();
		$this->store->rows = [
			'client-organisation' => [
				['id' => self::COMPANY, 'name' => 'Jansen Installatietechniek BV', 'locationId' => 'loc-1', 'contactName' => 'Linda Jansen', 'lifecycle' => 'active', 'tenant_id' => self::TENANT],
				['id' => self::OTHER, 'name' => 'Ander BV', 'locationId' => 'loc-1', 'lifecycle' => 'active', 'tenant_id' => self::TENANT],
			],
			'course' => [['id' => 'course-fgas', 'name' => 'F-gassen: herhaling en examen', 'tags' => ['examen']]],
			'cohort' => [
				['id' => 'ed-1', 'name' => 'F-gassen, 22 oktober 2026', 'courseId' => 'course-fgas', 'locationId' => 'loc-1', 'lifecycle' => 'planned', 'teacherIds' => []],
				['id' => 'ed-done', 'name' => 'F-gassen, 1 oktober 2026', 'courseId' => 'course-fgas', 'locationId' => 'loc-1', 'lifecycle' => 'completed'],
				['id' => 'ed-elsewhere', 'name' => 'F-gassen elders', 'courseId' => 'course-fgas', 'locationId' => 'loc-2', 'lifecycle' => 'planned'],
			],
			'session' => [['id' => 's-1', 'cohortId' => 'ed-1', 'startsAt' => '2026-10-22T08:30:00+02:00', 'endsAt' => '2026-10-22T16:30:00+02:00']],
			'learner-profile' => [
				['id' => 'lp-tom', 'ncUserId' => 'tom', 'givenName' => 'Tom', 'familyName' => 'Verbeek', 'birthDate' => '1988-06-12', 'organisationRef' => self::COMPANY],
				['id' => 'lp-youssef', 'ncUserId' => 'youssef', 'givenName' => 'Youssef', 'familyName' => 'El Amrani', 'organisationRef' => self::COMPANY],
				['id' => 'lp-stranger', 'ncUserId' => 'stranger', 'givenName' => 'Piet', 'familyName' => 'Ander', 'organisationRef' => self::OTHER],
			],
			'course-booking' => [],
			'enrolment' => [],
			'credential' => [],
			'vestiging' => [],
		];

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			fn (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array => $this->store->findAll($config, false, false)
		);
		$objectService->method('saveObject')->willReturnCallback(
			fn (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): object => $this->store->save((string)($options->target->schema), $object, ($options->uuid), false)
		);

		// A fixed day before the edition, so the booking stays coming whatever the date the suite runs on.
		$time = $this->createMock(ITimeFactory::class);
		$time->method('now')->willReturn(new \DateTimeImmutable('2026-10-09 09:00', new \DateTimeZone('Europe/Amsterdam')));
		$projection = new EmployerBookingProjection(objectService: $objectService, users: $this->createMock(IUserManager::class), time: $time);

		return new PortalEmployerBookings(objectService: $objectService, projection: $projection, logger: new NullLogger());
	}//end bookings()

	/**
	 * The stored booking.
	 *
	 * @param string $id The id.
	 *
	 * @return array<string, mixed>
	 */
	private function booking(string $id): array {
		return array_column($this->store->rows['course-booking'], null, 'id')[$id];
	}//end booking()

	/**
	 * Book two places, name both people, then supply the missing birth date: the booking moves from
	 * "two names missing" to "one birth date missing" to received with nothing waiting.
	 *
	 * @return void
	 */
	public function testABookingFromPlacesToCompleteDetails(): void {
		$service = $this->bookings();

		$booked = $service->book(organisationRef: self::COMPANY, body: ['cohortId' => 'ed-1', 'participantCount' => '2']);
		self::assertSame(201, $booked->status, json_encode($booked->body));
		$id = $booked->body['bookingRef'];
		self::assertSame('Vul de namen van 2 deelnemers in', $this->booking($id)['statusNote']);
		self::assertSame(self::COMPANY, $this->booking($id)['organisationRef']);

		self::assertSame(201, $service->addParticipant(organisationRef: self::COMPANY, body: ['bookingRef' => $id, 'learnerRef' => 'lp-tom'])->status);
		self::assertSame(201, $service->addParticipant(organisationRef: self::COMPANY, body: ['bookingRef' => $id, 'learnerRef' => 'lp-youssef'])->status);
		self::assertSame('Geboortedatum van 1 deelnemer ontbreekt', $this->booking($id)['statusNote']);
		self::assertSame('Tom Verbeek, Youssef El Amrani', $this->booking($id)['participantNames']);

		$supplied = $service->supplyBirthDate(organisationRef: self::COMPANY, body: ['learnerRef' => 'lp-youssef', 'birthDate' => '1994-03-14']);
		self::assertSame(200, $supplied->status);
		self::assertSame('1994-03-14', array_column($this->store->rows['learner-profile'], null, 'id')['lp-youssef']['birthDate']);
		self::assertSame('received', $this->booking($id)['employerStatus']);
		self::assertSame(0, $this->booking($id)['missingDetailsCount']);
		// The answer never carries the date back.
		self::assertArrayNotHasKey('birthDate', $supplied->body);
	}//end testABookingFromPlacesToCompleteDetails()

	/**
	 * An edition of another location, a past edition, or a number out of range is refused.
	 *
	 * @return void
	 */
	public function testOnlyThisCompanysOpenEditionsCanBeBooked(): void {
		$service = $this->bookings();

		self::assertSame(404, $service->book(organisationRef: self::COMPANY, body: ['cohortId' => 'ed-elsewhere', 'participantCount' => 1])->status);
		self::assertSame(404, $service->book(organisationRef: self::COMPANY, body: ['cohortId' => 'ed-done', 'participantCount' => 1])->status);
		self::assertSame(422, $service->book(organisationRef: self::COMPANY, body: ['cohortId' => 'ed-1', 'participantCount' => 13])->status);
		self::assertSame(403, $service->book(organisationRef: 'co-unknown', body: ['cohortId' => 'ed-1', 'participantCount' => 1])->status);
		self::assertSame([], $this->store->rows['course-booking']);
	}//end testOnlyThisCompanysOpenEditionsCanBeBooked()

	/**
	 * Another company's person or booking is refused, as is a person twice or a place too many.
	 *
	 * @return void
	 */
	public function testAPlaceGoesOnlyToHerOwnPeopleAndOnlyOnce(): void {
		$service = $this->bookings();
		$id = $service->book(organisationRef: self::COMPANY, body: ['cohortId' => 'ed-1', 'participantCount' => 1])->body['bookingRef'];

		self::assertSame(404, $service->addParticipant(organisationRef: self::COMPANY, body: ['bookingRef' => $id, 'learnerRef' => 'lp-stranger'])->status);
		self::assertSame(404, $service->addParticipant(organisationRef: self::OTHER, body: ['bookingRef' => $id, 'learnerRef' => 'lp-stranger'])->status);
		self::assertSame(201, $service->addParticipant(organisationRef: self::COMPANY, body: ['bookingRef' => $id, 'learnerRef' => 'lp-tom'])->status);
		self::assertSame(409, $service->addParticipant(organisationRef: self::COMPANY, body: ['bookingRef' => $id, 'learnerRef' => 'lp-tom'])->status);
		self::assertSame(409, $service->addParticipant(organisationRef: self::COMPANY, body: ['bookingRef' => $id, 'learnerRef' => 'lp-youssef'])->status);
		self::assertCount(1, $this->store->rows['enrolment']);
	}//end testAPlaceGoesOnlyToHerOwnPeopleAndOnlyOnce()

	/**
	 * A named person is enrolled from HR, not mandatory, at the edition's location, on the booking.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function testANamedPersonIsEnrolledFromHrOnTheEditionsLocation(): void {
		$service = $this->bookings();
		$id = $service->book(organisationRef: self::COMPANY, body: ['cohortId' => 'ed-1', 'participantCount' => 1])->body['bookingRef'];
		$service->addParticipant(organisationRef: self::COMPANY, body: ['bookingRef' => $id, 'learnerRef' => 'lp-tom']);

		$enrolment = $this->store->rows['enrolment'][0];
		self::assertSame(
			['tom', 'lp-tom', 'course-fgas', 'ed-1', 'loc-1', $id, self::COMPANY, 'hr', false],
			[
				$enrolment['learnerId'],
				$enrolment['learnerRef'],
				$enrolment['courseId'],
				$enrolment['cohortId'],
				$enrolment['locationId'],
				$enrolment['bookingRef'],
				$enrolment['organisationRef'],
				$enrolment['source'],
				$enrolment['mandatory'],
			]
		);
	}//end testANamedPersonIsEnrolledFromHrOnTheEditionsLocation()

	/**
	 * A birth date for someone else's employee, one the institute already holds, or one that is no real date is refused.
	 *
	 * @return void
	 */
	public function testABirthDateIsWrittenOnceAndOnlyForHerOwnPeople(): void {
		$service = $this->bookings();

		self::assertSame(404, $service->supplyBirthDate(organisationRef: self::COMPANY, body: ['learnerRef' => 'lp-stranger', 'birthDate' => '1990-01-01'])->status);
		self::assertSame(409, $service->supplyBirthDate(organisationRef: self::COMPANY, body: ['learnerRef' => 'lp-tom', 'birthDate' => '1990-01-01'])->status);
		self::assertSame(422, $service->supplyBirthDate(organisationRef: self::COMPANY, body: ['learnerRef' => 'lp-youssef', 'birthDate' => '14-03-1994'])->status);
		self::assertSame(422, $service->supplyBirthDate(organisationRef: self::COMPANY, body: ['learnerRef' => 'lp-youssef', 'birthDate' => '2026-02-30'])->status);
		$young = (new \DateTimeImmutable('today'))->modify('-10 years')->format('Y-m-d');
		self::assertSame(422, $service->supplyBirthDate(organisationRef: self::COMPANY, body: ['learnerRef' => 'lp-youssef', 'birthDate' => $young])->status, 'younger than 14');
		self::assertSame(422, $service->supplyBirthDate(organisationRef: self::COMPANY, body: ['learnerRef' => 'lp-youssef', 'birthDate' => '1900-01-01'])->status, 'older than 100');
		self::assertSame('1988-06-12', array_column($this->store->rows['learner-profile'], null, 'id')['lp-tom']['birthDate']);
		self::assertArrayNotHasKey('birthDate', array_column($this->store->rows['learner-profile'], null, 'id')['lp-youssef']);
	}//end testABirthDateIsWrittenOnceAndOnlyForHerOwnPeople()

	/**
	 * Each refused answer is named by its field: an empty one in `errors`, one of the wrong kind
	 * in `invalid`, so the portal's form says which field to change.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-linda-books-too-many-places-and-types-a-birth-date-the-wrong-way-round
	 */
	public function testARefusalNamesTheFieldsToChange(): void {
		$service = $this->bookings();

		$empty = $service->book(organisationRef: self::COMPANY, body: []);
		self::assertSame(expected: 422, actual: $empty->status);
		self::assertSame(expected: ['cohortId' => '', 'participantCount' => ''], actual: $empty->body['errors']);
		self::assertArrayNotHasKey(key: 'invalid', array: $empty->body);

		self::assertSame(
			expected: ['participantCount' => 'integer'],
			actual: $service->book(organisationRef: self::COMPANY, body: ['cohortId' => 'ed-1', 'participantCount' => 'twee'])->body['invalid']
		);
		$tooMany = $service->book(organisationRef: self::COMPANY, body: ['cohortId' => 'ed-1', 'participantCount' => '13']);
		self::assertSame(expected: ['participantCount' => 'range'], actual: $tooMany->body['invalid']);
		self::assertArrayNotHasKey(key: 'errors', array: $tooMany->body);

		self::assertSame(
			expected: ['bookingRef' => ''],
			actual: $service->addParticipant(organisationRef: self::COMPANY, body: ['learnerRef' => 'lp-tom'])->body['errors']
		);

		$wrongDate = $service->supplyBirthDate(organisationRef: self::COMPANY, body: ['learnerRef' => 'lp-youssef', 'birthDate' => '14-03-1994']);
		self::assertSame(expected: 'birth_date_invalid', actual: $wrongDate->body['error']);
		self::assertSame(expected: ['birthDate' => 'date'], actual: $wrongDate->body['invalid']);
		self::assertArrayNotHasKey(key: 'errors', array: $wrongDate->body);
		self::assertSame(
			expected: ['learnerRef' => '', 'birthDate' => ''],
			actual: $service->supplyBirthDate(organisationRef: self::COMPANY, body: [])->body['errors']
		);
		self::assertSame(expected: [], actual: $this->store->rows['course-booking']);
	}//end testARefusalNamesTheFieldsToChange()
}//end class
