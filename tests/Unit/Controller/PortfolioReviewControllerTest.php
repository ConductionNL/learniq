<?php

/**
 * Tests for PortfolioReviewController.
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
 *
 * @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\PortfolioReviewController;
use OCA\Learniq\Kernel\Contracts\PortfolioReviewServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PortfolioReviewController.
 */
class PortfolioReviewControllerTest extends TestCase {

	/**
	 * The controller for a signed-in caller, or none.
	 *
	 * @param bool $signedIn Whether there is a user.
	 *
	 * @return PortfolioReviewController
	 */
	private function controller(bool $signedIn = true): PortfolioReviewController {
		$review = $this->createStub(PortfolioReviewServiceInterface::class);
		$review->method('read')->willReturnCallback(
			static fn (string $portfolioId): ?array => $portfolioId === 'pf-1' ? ['id' => 'pf-1', 'title' => 'Stage BOL', 'canGrade' => true, 'entries' => []] : null
		);

		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $this->createStub(IUser::class) : null);

		return new PortfolioReviewController(request: $this->createStub(IRequest::class), userSession: $session, review: $review);
	}//end controller()

	/**
	 * A readable portfolio is answered; one that is missing or not readable is a 404.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio
	 */
	public function testAReadablePortfolioIsAnsweredAndAnUnreadableOneIsNotFound(): void {
		$found = $this->controller()->show(id: 'pf-1');
		self::assertSame(Http::STATUS_OK, $found->getStatus());
		self::assertSame('Stage BOL', $found->getData()['title']);
		self::assertTrue($found->getData()['canGrade']);
		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->show(id: 'pf-hidden')->getStatus());
	}//end testAReadablePortfolioIsAnsweredAndAnUnreadableOneIsNotFound()

	/**
	 * A request without a session is unauthorised.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio
	 */
	public function testARequestWithoutASessionIsUnauthorised(): void {
		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(signedIn: false)->show(id: 'pf-1')->getStatus());
	}//end testARequestWithoutASessionIsUnauthorised()
}//end class
