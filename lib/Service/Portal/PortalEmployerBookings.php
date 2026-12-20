<?php

/**
 * Learniq PortalEmployerBookings
 *
 * What an employer does in the portal: book places on an edition, name a
 * participant for a place, and supply a participant's missing birth date.
 * The company is always the one portaliq resolved from her account's claim
 * (`organisationRef`), never a value the form sent, and every row she names
 * must belong to that company (employer-portal-audience).
 *
 * WHY TWO STEPS TO BOOK. Portaliq's forms have no multi-select, and the
 * board asks for the number of places first ("De namen vult u in de volgende
 * stap in"). So a booking is made for a number of places, and each place gets
 * its participant afterwards, one at a time. A place without a name keeps the
 * booking on "Wacht op u".
 *
 * WHY THE BIRTH DATE IS WRITE-ONLY. The exam institution needs it; the
 * employer supplies it, and never reads it back. Her collections project only
 * whether it is missing (`detailsStatus`), not the date.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Portal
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

namespace OCA\Learniq\Service\Portal;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Kernel\Contracts\PortalEmployerBookingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Checks and stores an employer's bookings, participants and birth dates.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
 */
class PortalEmployerBookings implements PortalEmployerBookingsInterface {

	private const REGISTER = 'learniq';

	/**
	 * The most places one booking may hold; more is an incompany day.
	 */
	public const MAX_PLACES = 12;

	/**
	 * The withdrawal reason of a participant whose employer sent a colleague instead.
	 *
	 * @var string
	 */
	public const SUBSTITUTED = 'vervangen door collega';

	/**
	 * Constructor.
	 *
	 * @param ObjectService             $objectService Writes the rows.
	 * @param EmployerBookingProjection $projection    Reads rows and re-derives a booking.
	 * @param LoggerInterface           $logger        PSR logger.
	 * @param ITimeFactory|null          $time          The clock the substitution deadline is read against; the system clock when absent.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly EmployerBookingProjection $projection,
		private readonly LoggerInterface $logger,
		private readonly ?ITimeFactory $time = null,
	) {
	}//end __construct()

	/**
	 * Book a number of places on an edition of the company's location.
	 *
	 * @param string               $organisationRef The company, from the claim.
	 * @param array<string, mixed> $body            `cohortId`, `participantCount`.
	 *
	 * @return PortalOutcome 201 with the booking, or 403 / 404 / 409 / 422 / 502.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function book(string $organisationRef, array $body): PortalOutcome {
		$answers = new PortalAnswers();
		$cohortId = $answers->text(field: 'cohortId', value: ($body['cohortId'] ?? null));
		$places = $answers->count(field: 'participantCount', value: ($body['participantCount'] ?? null), min: 1, max: self::MAX_PLACES);
		if ($cohortId === '' || $places === null) {
			return $answers->refused(error: 'incomplete', reason: 'incomplete');
		}

		$request = ['organisationRef' => $organisationRef, 'cohortId' => $cohortId, 'places' => $places];
		return $this->guarded(work: fn (): PortalOutcome => $this->bookPlaces(request: $request));
	}//end book()

	/**
	 * Book the places on an edition of the company's location that is still planned.
	 *
	 * @param array<string, mixed> $request `organisationRef`, `cohortId` and `places`.
	 *
	 * @return PortalOutcome 201 with the booking, or 403 / 404.
	 *
	 * @throws \Throwable When OpenRegister cannot be read or written.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	private function bookPlaces(array $request): PortalOutcome {
		$company = $this->company(organisationRef: $request['organisationRef']);
		if ($company === null) {
			return new PortalOutcome(status: 403, body: ['error' => 'unknown_company'], reason: 'unknown-company');
		}

		$cohort = $this->projection->one(schema: 'cohort', id: $request['cohortId']);
		if (self::isBookable(cohort: $cohort, company: $company) === false) {
			return new PortalOutcome(status: 404, body: ['error' => 'edition_not_bookable'], reason: 'edition-not-bookable');
		}

		$row = $this->bookingRow(company: $company, request: $request + ['courseId' => ($cohort['courseId'] ?? null)]);
		$saved = $this->inCompanyOrganisation(company: $company, write: fn (): array => $this->save(schema: 'course-booking', row: $row));
		$booking = ($this->projection->project(bookingId: (string)($saved['id'] ?? '')) ?? $saved);

		return new PortalOutcome(status: 201, body: $this->bookingBody(booking: $booking));
	}//end bookPlaces()

	/**
	 * Whether the edition exists, is at the company's location and is still planned.
	 *
	 * @param array<string, mixed>|null $cohort  The edition, or null.
	 * @param array<string, mixed>      $company The company.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	private static function isBookable(?array $cohort, array $company): bool {
		$here = ($cohort !== null && ($cohort['locationId'] ?? null) === ($company['locationId'] ?? ''));
		return ($here === true && ($cohort['lifecycle'] ?? '') === 'planned');
	}//end isBookable()

	/**
	 * The booking row: the places asked, no participants yet, received.
	 *
	 * @param array<string, mixed> $company The company.
	 * @param array<string, mixed> $request `organisationRef`, `cohortId`, `places` and `courseId`.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	private function bookingRow(array $company, array $request): array {
		return [
			'organisationRef' => $request['organisationRef'],
			'cohortId' => $request['cohortId'],
			'courseId' => $request['courseId'],
			'participantCount' => $request['places'],
			'participantRefs' => [],
			'missingDetailsCount' => 0,
			'requestedAt' => self::requestedAt(),
			'requestedByName' => ($company['contactName'] ?? null),
			'lifecycle' => 'received',
			'tenant_id' => ($company['tenant_id'] ?? null),
		];
	}//end bookingRow()

	/**
	 * Now in the booking zone, as an ATOM time.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	private static function requestedAt(): string {
		return (new DateTimeImmutable('now', new DateTimeZone(EmployerBookingFacts::ZONE)))->format(DATE_ATOM);
	}//end requestedAt()

	/**
	 * Name one of the company's people for an open place of its booking.
	 *
	 * @param string               $organisationRef The company, from the claim.
	 * @param array<string, mixed> $body            `bookingRef`, `learnerRef`.
	 *
	 * @return PortalOutcome 201 with the booking, or 403 / 404 / 409 / 422 / 502.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function addParticipant(string $organisationRef, array $body): PortalOutcome {
		$answers = new PortalAnswers();
		$bookingId = $answers->text(field: 'bookingRef', value: ($body['bookingRef'] ?? null));
		$learnerRef = $answers->text(field: 'learnerRef', value: ($body['learnerRef'] ?? null));
		if ($bookingId === '' || $learnerRef === '') {
			return $answers->refused(error: 'incomplete', reason: 'incomplete');
		}

		$request = ['organisationRef' => $organisationRef, 'bookingId' => $bookingId, 'learnerRef' => $learnerRef];
		return $this->guarded(work: fn (): PortalOutcome => $this->nameParticipant(request: $request));
	}//end addParticipant()

	/**
	 * Enrol one of the company's people on an open place of its own booking.
	 *
	 * @param array<string, string> $request `organisationRef`, `bookingId` and `learnerRef`.
	 *
	 * @return PortalOutcome 201 with the booking, or 404 / 409.
	 *
	 * @throws \Throwable When OpenRegister cannot be read or written.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	private function nameParticipant(array $request): PortalOutcome {
		$booking = $this->projection->one(schema: 'course-booking', id: $request['bookingId']);
		$profile = $this->projection->one(schema: 'learner-profile', id: $request['learnerRef']);
		$refusal = $this->participantRefusal(rows: ['booking' => $booking, 'profile' => $profile], request: $request);
		if ($refusal !== null) {
			return $refusal;
		}

		$cohort = ($this->projection->one(schema: 'cohort', id: (string)($booking['cohortId'] ?? '')) ?? []);
		$job = $request + ['ncUserId' => (string)($profile['ncUserId'] ?? ''), 'cohort' => $cohort];
		$this->save(schema: 'enrolment', row: $this->enrolmentRow(booking: $booking, job: $job));
		$booking = ($this->projection->project(bookingId: $request['bookingId']) ?? $booking);

		return new PortalOutcome(status: 201, body: $this->bookingBody(booking: $booking));
	}//end nameParticipant()

	/**
	 * Why the person cannot be named: the booking or the person is not the company's (404), or the place is refused.
	 *
	 * @param array<string, array<string, mixed>|null> $rows    The `booking` and the learner `profile`, each null when missing.
	 * @param array<string, string>                    $request `organisationRef` and `learnerRef`.
	 *
	 * @return PortalOutcome|null Null when the person may be named.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	private function participantRefusal(array $rows, array $request): ?PortalOutcome {
		$owner = $request['organisationRef'];
		if (self::isTheirs(row: $rows['booking'], owner: $owner) === false || self::isTheirs(row: $rows['profile'], owner: $owner) === false) {
			return new PortalOutcome(status: 404, body: ['error' => 'not_found'], reason: 'not-yours');
		}

		return $this->placeRefusal(booking: $rows['booking'], learnerRef: $request['learnerRef']);
	}//end participantRefusal()

	/**
	 * The participant's enrolment: from HR, not mandatory, on the booking's edition.
	 *
	 * @param array<string, mixed> $booking The booking.
	 * @param array<string, mixed> $job     `organisationRef`, `bookingId`, `learnerRef`, the learner's `ncUserId` and the `cohort`.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	private function enrolmentRow(array $booking, array $job): array {
		return [
			'learnerId' => $job['ncUserId'],
			'learnerRef' => $job['learnerRef'],
			'courseId' => ($booking['courseId'] ?? ($job['cohort']['courseId'] ?? null)),
			'cohortId' => ($booking['cohortId'] ?? null),
			'locationId' => ($job['cohort']['locationId'] ?? null),
			'bookingRef' => $job['bookingId'],
			'organisationRef' => $job['organisationRef'],
			'source' => 'hr',
			'mandatory' => false,
			'requestedAt' => self::requestedAt(),
			'tenant_id' => ($booking['tenant_id'] ?? null),
		];
	}//end enrolmentRow()

	/**
	 * Store a birth date for one of the company's participants.
	 *
	 * @param string               $organisationRef The company, from the claim.
	 * @param array<string, mixed> $body            `learnerRef`, `birthDate` (yyyy-mm-dd).
	 *
	 * @return PortalOutcome 200 `{learnerRef, detailsStatus}`, or 404 / 409 / 422 / 502.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-supplies-a-missing-birth-date-and-never-reads-it
	 */
	public function supplyBirthDate(string $organisationRef, array $body): PortalOutcome {
		$answers = new PortalAnswers();
		$learnerRef = $answers->text(field: 'learnerRef', value: ($body['learnerRef'] ?? null));
		$birthDate = $this->answeredBirthDate(answers: $answers, value: ($body['birthDate'] ?? null));
		if ($learnerRef === '' || $birthDate === null) {
			return $answers->refused(error: 'birth_date_invalid', reason: 'birth-date-invalid');
		}

		return $this->guarded(
			work: function () use ($organisationRef, $learnerRef, $birthDate): PortalOutcome {
				$profile = $this->projection->one(schema: 'learner-profile', id: $learnerRef);
				if ($profile === null || ($profile['organisationRef'] ?? null) !== $organisationRef) {
					return new PortalOutcome(status: 404, body: ['error' => 'not_found'], reason: 'not-yours');
				}

				// A date the institute already holds is never overwritten from the portal.
				if (trim((string)($profile['birthDate'] ?? '')) !== '') {
					return new PortalOutcome(status: 409, body: ['error' => 'already_known'], reason: 'already-known');
				}

				$this->save(schema: 'learner-profile', row: array_merge($profile, ['birthDate' => $birthDate]));
				$bookings = [];
				foreach ($this->projection->many(schema: 'enrolment', filters: ['learnerRef' => $learnerRef]) as $enrolment) {
					$bookingRef = (string)($enrolment['bookingRef'] ?? '');
					if ($bookingRef !== '' && isset($bookings[$bookingRef]) === false) {
						$bookings[$bookingRef] = true;
						$this->projection->project(bookingId: $bookingRef);
					}
				}

				return new PortalOutcome(status: 200, body: ['learnerRef' => $learnerRef, 'detailsStatus' => 'complete']);
			}
		);
	}//end supplyBirthDate()

	/**
	 * Send one of the company's people in place of a participant, before the deadline.
	 *
	 * The booking keeps its place: the replaced participant's enrolment is
	 * withdrawn with the reason in words, and the substitute's created. After
	 * the deadline the request is refused with the deadline in words.
	 *
	 * @param string               $organisationRef The company, from the claim.
	 * @param array<string, mixed> $body            `bookingRef` and `learnerRef` (replaced), or the replaced
	 *                                              participant's `enrolmentId` (the row action on her
	 *                                              participants list), and `substituteRef` (sent instead).
	 *
	 * @return PortalOutcome 200 with the booking, or 404 / 409 / 422 / 502.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-sends-a-colleague-in-place-of-a-participant-before-the-deadline
	 */
	public function substituteParticipant(string $organisationRef, array $body): PortalOutcome {
		if ($this->incompleteSubstitution(body: $body) === true) {
			return new PortalOutcome(status: 422, body: ['error' => 'incomplete'], reason: 'incomplete');
		}

		return $this->guarded(
			work: fn (): PortalOutcome => $this->substitute(organisationRef: $organisationRef, body: $body)
		);
	}//end substituteParticipant()

	/**
	 * Whether a substitution request misses its substitute, or both ways to name the replaced participant.
	 *
	 * @param array<string, mixed> $body The request.
	 *
	 * @return bool
	 */
	private function incompleteSubstitution(array $body): bool {
		$named = ($this->text(value: ($body['bookingRef'] ?? null)) !== '' && $this->text(value: ($body['learnerRef'] ?? null)) !== '');

		return ($this->text(value: ($body['substituteRef'] ?? null)) === ''
			|| ($named === false && $this->text(value: ($body['enrolmentId'] ?? null)) === ''));
	}//end incompleteSubstitution()

	/**
	 * Resolve the booking and the replaced participant of a substitution, then swap.
	 *
	 * @param string               $organisationRef The company, from the claim.
	 * @param array<string, mixed> $body            The complete request.
	 *
	 * @return PortalOutcome
	 */
	private function substitute(string $organisationRef, array $body): PortalOutcome {
		$refs = $this->substitutionRefs(organisationRef: $organisationRef, body: $body);
		if ($refs instanceof PortalOutcome) {
			return $refs;
		}

		$substituteRef = $this->text(value: ($body['substituteRef'] ?? null));
		if ($refs[1] === $substituteRef) {
			return new PortalOutcome(status: 422, body: ['error' => 'incomplete'], reason: 'incomplete');
		}

		return $this->swapIn(
			organisationRef: $organisationRef,
			refs: ['booking' => $refs[0], 'learner' => $refs[1], 'substitute' => $substituteRef]
		);
	}//end substitute()

	/**
	 * Swap the substitute in for the replaced participant when both are the company's own.
	 *
	 * @param string                $organisationRef The company, from the claim.
	 * @param array<string, string> $refs            `booking`, `learner` (replaced) and `substitute`.
	 *
	 * @return PortalOutcome
	 */
	private function swapIn(string $organisationRef, array $refs): PortalOutcome {
		$booking    = $this->projection->one(schema: 'course-booking', id: $refs['booking']);
		$substitute = $this->projection->one(schema: 'learner-profile', id: $refs['substitute']);
		if (self::isTheirs(row: $booking, owner: $organisationRef) === false || self::isTheirs(row: $substitute, owner: $organisationRef) === false) {
			return new PortalOutcome(status: 404, body: ['error' => 'not_found'], reason: 'not-yours');
		}

		$replaced = $this->substitutionRefusal(booking: $booking, refs: $refs);
		if ($replaced instanceof PortalOutcome) {
			return $replaced;
		}

		$this->swap(replaced: $replaced, substitute: $substitute);
		$booking = ($this->projection->project(bookingId: $refs['booking']) ?? $booking);

		return new PortalOutcome(status: 200, body: $this->bookingBody(booking: $booking));
	}//end swapIn()

	/**
	 * Whether a projected row exists and belongs to the company.
	 *
	 * @param array<string, mixed>|null $row   The row, or null.
	 * @param string                    $owner The company.
	 *
	 * @return bool
	 */
	private static function isTheirs(?array $row, string $owner): bool {
		return ($row !== null && ($row['organisationRef'] ?? null) === $owner);
	}//end isTheirs()

	/**
	 * The booking and the replaced participant a substitution names: given
	 * as `bookingRef` and `learnerRef`, or read from her own company's
	 * enrolment the row action stamps as `enrolmentId`.
	 *
	 * @param string               $organisationRef The company, from the claim.
	 * @param array<string, mixed> $body            The request.
	 *
	 * @return PortalOutcome|array{0: string, 1: string} The refusal, or the booking id and the replaced participant.
	 *
	 * @spec openspec/changes/archive/2026-11-24-employer-substitutes-a-colleague/tasks.md#T4
	 */
	private function substitutionRefs(string $organisationRef, array $body): PortalOutcome|array {
		$bookingId = $this->text(value: ($body['bookingRef'] ?? null));
		$learnerRef = $this->text(value: ($body['learnerRef'] ?? null));
		if ($bookingId !== '' && $learnerRef !== '') {
			return [$bookingId, $learnerRef];
		}

		$enrolment = $this->projection->one(schema: 'enrolment', id: $this->text(value: ($body['enrolmentId'] ?? null)));
		if ($enrolment === null || ($enrolment['organisationRef'] ?? null) !== $organisationRef) {
			return new PortalOutcome(status: 404, body: ['error' => 'not_found'], reason: 'not-yours');
		}

		$bookingId = (string)($enrolment['bookingRef'] ?? '');
		$learnerRef = (string)($enrolment['learnerRef'] ?? '');
		if ($bookingId === '' || $learnerRef === '') {
			return new PortalOutcome(status: 404, body: ['error' => 'not_on_booking'], reason: 'not-on-booking');
		}

		return [$bookingId, $learnerRef];
	}//end substitutionRefs()

	/**
	 * Why a substitution cannot go ahead, or the enrolment it replaces.
	 *
	 * @param array<string, mixed>  $booking The booking.
	 * @param array<string, string> $refs    `learner`, the participant to replace, and `substitute`, the colleague sent instead.
	 *
	 * @return PortalOutcome|array<string, mixed> The refusal, or the replaced enrolment.
	 */
	private function substitutionRefusal(array $booking, array $refs): PortalOutcome|array {
		if (in_array(($booking['lifecycle'] ?? 'received'), ['received', 'confirmed'], true) === false) {
			return new PortalOutcome(status: 409, body: ['error' => 'booking_closed'], reason: 'booking-closed');
		}

		$replaced = null;
		foreach ($this->projection->many(schema: 'enrolment', filters: ['bookingRef' => (string)($booking['id'] ?? '')]) as $enrolment) {
			if (($enrolment['lifecycle'] ?? '') === 'withdrawn') {
				continue;
			}

			if (($enrolment['learnerRef'] ?? null) === $refs['substitute']) {
				return new PortalOutcome(status: 409, body: ['error' => 'already_on_booking'], reason: 'already-on-booking');
			}

			if (($enrolment['learnerRef'] ?? null) === $refs['learner']) {
				$replaced = $enrolment;
			}
		}

		if ($replaced === null) {
			return new PortalOutcome(status: 404, body: ['error' => 'not_on_booking'], reason: 'not-on-booking');
		}

		$cohort = ($this->projection->one(schema: 'cohort', id: (string)($booking['cohortId'] ?? '')) ?? []);
		$late = SubstitutionDeadline::refusal(
			deadline: SubstitutionDeadline::moment(cohort: $cohort, firstDay: ($booking['firstDay'] ?? null)),
			now: $this->now()
		);
		if ($late !== null) {
			return new PortalOutcome(status: 409, body: ['error' => 'too_late', 'message' => $late], reason: 'too-late');
		}

		return $replaced;
	}//end substitutionRefusal()

	/**
	 * Withdraw the replaced participant's enrolment and enrol the substitute on the same booking.
	 *
	 * The substitute is enrolled first: a withdrawn enrolment cannot be put
	 * back, so when the substitute's enrolment cannot be written the replaced
	 * participant stays enrolled and the request can be sent again.
	 *
	 * @param array<string, mixed> $replaced   The replaced participant's enrolment.
	 * @param array<string, mixed> $substitute The substitute's learner profile.
	 *
	 * @return void
	 */
	private function swap(array $replaced, array $substitute): void {
		$enrolment = $replaced;
		unset($enrolment['@self'], $enrolment['id'], $enrolment['uuid'], $enrolment['withdrawReason']);
		$this->save(
			schema: 'enrolment',
			row: array_merge(
				$enrolment,
				[
					'learnerId' => (string)($substitute['ncUserId'] ?? ''),
					'learnerRef' => (string)($substitute['id'] ?? ''),
					'lifecycle' => ($replaced['lifecycle'] ?? 'pending'),
					'requestedAt' => $this->now()->format(DATE_ATOM),
				]
			)
		);

		$withdrawn = $replaced;
		unset($withdrawn['@self']);
		$withdrawn['lifecycle'] = 'withdrawn';
		$withdrawn['withdrawReason'] = self::SUBSTITUTED;
		$this->save(schema: 'enrolment', row: $withdrawn);
	}//end swap()

	/**
	 * The moment of the request.
	 *
	 * @return DateTimeImmutable
	 */
	private function now(): DateTimeImmutable {
		$zone = new DateTimeZone(EmployerBookingFacts::ZONE);
		if ($this->time === null) {
			return new DateTimeImmutable('now', $zone);
		}

		return (new DateTimeImmutable('@'.$this->time->getTime()))->setTimezone($zone);
	}//end now()

	/**
	 * Why a person cannot take a place on this booking, or null when they can.
	 *
	 * @param array<string, mixed> $booking    The booking.
	 * @param string               $learnerRef The person.
	 *
	 * @return PortalOutcome|null
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 */
	private function placeRefusal(array $booking, string $learnerRef): ?PortalOutcome {
		if (in_array(($booking['lifecycle'] ?? 'received'), ['received', 'confirmed'], true) === false) {
			return new PortalOutcome(status: 409, body: ['error' => 'booking_closed'], reason: 'booking-closed');
		}

		$taken = 0;
		foreach ($this->projection->many(schema: 'enrolment', filters: ['bookingRef' => (string)($booking['id'] ?? '')]) as $enrolment) {
			if (($enrolment['lifecycle'] ?? '') === 'withdrawn') {
				continue;
			}

			if (($enrolment['learnerRef'] ?? null) === $learnerRef) {
				return new PortalOutcome(status: 409, body: ['error' => 'already_on_booking'], reason: 'already-on-booking');
			}

			$taken++;
		}

		if ($taken >= (int)($booking['participantCount'] ?? 0)) {
			return new PortalOutcome(status: 409, body: ['error' => 'no_place_left'], reason: 'no-place-left');
		}

		return null;
	}//end placeRefusal()

	/**
	 * The active company this claim names, or null.
	 *
	 * @param string $organisationRef The claim.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 */
	private function company(string $organisationRef): ?array {
		$company = $this->projection->one(schema: 'client-organisation', id: $organisationRef);
		if ($company === null || ($company['lifecycle'] ?? 'active') !== 'active') {
			return null;
		}

		return $company;
	}//end company()

	/**
	 * The form's birth date if it is one, else null with the answer refused
	 * as not a `date`.
	 *
	 * @param PortalAnswers $answers The form's answers.
	 * @param mixed         $value   What the form sent.
	 *
	 * @return string|null `yyyy-mm-dd`.
	 */
	private function answeredBirthDate(PortalAnswers $answers, mixed $value): ?string {
		$birthDate = $this->birthDate(value: $answers->text(field: 'birthDate', value: $value));
		if ($birthDate === null) {
			$answers->wrongKind(field: 'birthDate', kind: 'date');
		}

		return $birthDate;
	}//end answeredBirthDate()

	/**
	 * A birth date that is a real day between 100 and 14 years ago, or null.
	 *
	 * @param string $value What the form sent.
	 *
	 * @return string|null `yyyy-mm-dd`.
	 */
	private function birthDate(string $value): ?string {
		$parts = [];
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1 || checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) === false) {
			return null;
		}

		$date = new DateTimeImmutable($value);
		$today = new DateTimeImmutable('today');
		if ($date > $today->modify('-14 years') || $date < $today->modify('-100 years')) {
			return null;
		}

		return $value;
	}//end birthDate()

	/**
	 * What the employer reads back about a booking.
	 *
	 * @param array<string, mixed> $booking The stored booking.
	 *
	 * @return array<string, mixed>
	 */
	private function bookingBody(array $booking): array {
		return [
			'bookingRef' => (string)($booking['id'] ?? ($booking['uuid'] ?? '')),
			'participantCount' => ($booking['participantCount'] ?? null),
			'employerStatus' => ($booking['employerStatus'] ?? null),
			'statusNote' => ($booking['statusNote'] ?? null),
		];
	}//end bookingBody()

	/**
	 * Run a write, turning a failure into a 502 that leaks nothing.
	 *
	 * @param callable(): PortalOutcome $work The write.
	 *
	 * @return PortalOutcome
	 */
	private function guarded(callable $work): PortalOutcome {
		try {
			return $work();
		} catch (Throwable $exception) {
			$this->logger->error(
				'[PortalEmployerBookings] An employer write failed: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return new PortalOutcome(status: 502, body: ['error' => 'downstream_error'], reason: 'downstream');
		}
	}//end guarded()

	/**
	 * Run a write acting for the company's OpenRegister organisation, so a
	 * row created without a user gets the company's organisation and not the
	 * default one. A company without an organisation writes as before.
	 *
	 * @param array<string, mixed>        $company The company row, with its `@self`.
	 * @param callable(): array<string, mixed> $write   The write.
	 *
	 * @return array<string, mixed> What the write answered.
	 *
	 * @throws \Throwable When OpenRegister cannot be written, or the organisation does not exist.
	 *
	 * @spec openspec/changes/system-saved-bookings-get-the-employer-organisation/specs/portal-contribution/spec.md#requirement-a-booking-an-employer-makes-belongs-to-the-companys-organisation
	 */
	private function inCompanyOrganisation(array $company, callable $write): array {
		$organisation = (string)($company['@self']['organisation'] ?? '');
		if ($organisation === '') {
			return $write();
		}

		return $this->objectService->runForOrganisation(organisationUuid: $organisation, operation: $write);
	}//end inCompanyOrganisation()

	/**
	 * Store a row; answers it as stored.
	 *
	 * @param string               $schema The schema slug.
	 * @param array<string, mixed> $row    The row.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws \Throwable When OpenRegister cannot be written.
	 */
	private function save(string $schema, array $row): array {
		$saved = $this->objectService->saveObject(
			object: $row,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: $schema)),
			_rbac: false,
			_multitenancy: false
		);

		return (array)$saved->jsonSerialize();
	}//end save()

	/**
	 * A string value, trimmed, or ''.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private function text(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()
}//end class
