<?php

/**
 * Tests for PortfolioReviewService.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\PortfolioReviewService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PortfolioReviewService.
 */
class PortfolioReviewServiceTest extends TestCase {

	/**
	 * The service over a store holding the given records by id and the given entries.
	 *
	 * @param array<string, array<string, mixed>> $records Records by uuid (the portfolio and what entries refer to).
	 * @param array<int, array<string, mixed>>    $entries The portfolio's entries.
	 *
	 * @return PortfolioReviewService
	 */
	private function service(array $records, array $entries = []): PortfolioReviewService {
		$store = $this->createStub(ObjectService::class);
		$store->method('find')->willReturnCallback(
			static fn (string $id): mixed => isset($records[$id]) === true ? OrEntityFactory::make($records[$id]) : null
		);
		$store->method('findAll')->willReturn(OrEntityFactory::makeMany($entries, 'portfolio-entry'));

		return new PortfolioReviewService(objectService: $store);
	}//end service()

	/**
	 * A submitted course-bound portfolio can be graded, and each entry shows its reflection, file or resolved record.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio
	 */
	public function testEntriesAreResolvedAndASubmittedCourseBoundPortfolioCanBeGraded(): void {
		$service = $this->service(
			records: [
				'pf-1'  => ['title' => 'Stage BOL', 'kind' => 'course-bound', 'lifecycle' => 'submitted', 'gradeValue' => 7.5],
				'sub-1' => ['title' => 'Essay on care'],
				'cr-1'  => ['name' => 'First aid'],
			],
			entries: [
				['id' => 'e-1', 'evidenceKind' => 'reflection', 'title' => 'Week 1', 'reflectionText' => 'I learned a lot.'],
				['id' => 'e-2', 'evidenceKind' => 'file', 'title' => 'Photo', 'attachmentRef' => 'files/123'],
				['id' => 'e-3', 'evidenceKind' => 'submission', 'title' => 'Essay', 'submissionId' => 'sub-1'],
				['id' => 'e-4', 'evidenceKind' => 'credential', 'title' => 'EHBO', 'credentialId' => 'cr-1'],
			],
		);

		$answer = $service->read(portfolioId: 'pf-1');

		self::assertSame('Stage BOL', $answer['title']);
		self::assertSame(7.5, $answer['gradeValue']);
		self::assertTrue($answer['canGrade']);
		self::assertSame(
			[
				['id' => 'e-1', 'evidenceKind' => 'reflection', 'title' => 'Week 1', 'detail' => 'I learned a lot.'],
				['id' => 'e-2', 'evidenceKind' => 'file', 'title' => 'Photo', 'detail' => 'files/123'],
				['id' => 'e-3', 'evidenceKind' => 'submission', 'title' => 'Essay', 'detail' => 'Essay on care'],
				['id' => 'e-4', 'evidenceKind' => 'credential', 'title' => 'EHBO', 'detail' => 'First aid'],
			],
			$answer['entries']
		);
	}//end testEntriesAreResolvedAndASubmittedCourseBoundPortfolioCanBeGraded()

	/**
	 * Only a submitted course-bound portfolio can be graded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio
	 */
	public function testOnlyASubmittedCourseBoundPortfolioCanBeGraded(): void {
		self::assertFalse($this->service(records: ['pf' => ['kind' => 'course-bound', 'lifecycle' => 'draft']])->read(portfolioId: 'pf')['canGrade']);
		self::assertFalse($this->service(records: ['pf' => ['kind' => 'showcase', 'lifecycle' => 'submitted']])->read(portfolioId: 'pf')['canGrade']);
	}//end testOnlyASubmittedCourseBoundPortfolioCanBeGraded()

	/**
	 * A reference to a missing record shows nothing, and a record without a label shows its id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio
	 */
	public function testAMissingReferenceShowsNothingAndAnUnlabelledOneItsId(): void {
		$answer = $this->service(
			records: ['pf' => ['kind' => 'showcase'], 'wa-1' => ['score' => 3]],
			entries: [
				['id' => 'e-1', 'evidenceKind' => 'submission', 'submissionId' => 'gone'],
				['id' => 'e-2', 'evidenceKind' => 'werkproces-assessment', 'werkprocesAssessmentId' => 'wa-1'],
				['id' => 'e-3', 'evidenceKind' => 'credential'],
			],
		)->read(portfolioId: 'pf');

		self::assertSame(['', 'wa-1', ''], array_column($answer['entries'], 'detail'));
	}//end testAMissingReferenceShowsNothingAndAnUnlabelledOneItsId()

	/**
	 * An unknown portfolio answers null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio
	 */
	public function testAnUnknownPortfolioAnswersNull(): void {
		self::assertNull($this->service(records: [])->read(portfolioId: 'nope'));
		self::assertNull($this->service(records: [])->read(portfolioId: ''));
	}//end testAnUnknownPortfolioAnswersNull()
}//end class
