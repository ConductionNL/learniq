<?php

// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\LearningRecordShareVerifyPageController;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * A shared learning record's verification link opens a public page, with no session.
 *
 * @spec openspec/specs/portable-learning-record/spec.md#requirement-a-public-verification-page-resolves-an-active-unexpired-share-and-denies-otherwise
 */
class LearningRecordShareVerifyPageControllerTest extends TestCase {

	/**
	 * The page is the app's template in the public layout and hands the script the id only.
	 *
	 * @return void
	 */
	public function testThePageHandsTheScriptTheShareIdOnly(): void {
		$initialState = $this->createMock(IInitialState::class);
		$initialState->expects($this->once())->method('provideInitialState')->with('share-verify-id', 'share-1');

		$controller = new LearningRecordShareVerifyPageController(
			request: $this->createMock(IRequest::class),
			initialState: $initialState,
		);
		$response = $controller->open(shareId: 'share-1');

		$this->assertSame('index', $response->getTemplateName());
		$this->assertSame('learniq', $response->getApp());
		$this->assertSame(TemplateResponse::RENDER_AS_PUBLIC, $response->getRenderAs());
	}//end testThePageHandsTheScriptTheShareIdOnly()

	/**
	 * The page route is public, so it loads without a session, and rate limited.
	 *
	 * @return void
	 */
	public function testThePageRouteIsPublicAndRateLimited(): void {
		$method = new \ReflectionMethod(LearningRecordShareVerifyPageController::class, 'open');
		$attributes = array_map(static fn (\ReflectionAttribute $attribute): string => $attribute->getName(), $method->getAttributes());

		$this->assertContains(PublicPage::class, $attributes);
		$this->assertContains(NoCSRFRequired::class, $attributes);
		$this->assertContains(AnonRateLimit::class, $attributes);
	}//end testThePageRouteIsPublicAndRateLimited()
}//end class
