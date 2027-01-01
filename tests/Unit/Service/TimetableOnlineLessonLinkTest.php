<?php

/**
 * Tests for the online lesson link of a timetable session.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/timetable-online-lesson-link/spec.md#requirement-online-meeting-link-on-a-lesson
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\LessonNoteReader;
use OCA\Learniq\Service\TimetableProjector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Only an https meeting link is stored on a session or shown on a page.
 */
#[CoversClass(TimetableProjector::class)]
class TimetableOnlineLessonLinkTest extends TestCase {

	/**
	 * The projector over a mocked note reader.
	 *
	 * @return TimetableProjector
	 */
	private function projector(): TimetableProjector {
		return new TimetableProjector(new NullLogger(), $this->createMock(LessonNoteReader::class));
	}//end projector()

	/**
	 * Links that must not reach a page, and why.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function unsafeLinks(): array {
		return [
			'javascript scheme' => ['javascript:alert(1)'],
			'plain http' => ['http://meet.example.org/les'],
			'ftp' => ['ftp://meet.example.org/les'],
			'https without a host' => ['https:///les'],
			'whitespace in the host' => ['https://meet example.org'],
			'not a string' => [42],
			'absent' => [null],
		];
	}//end unsafeLinks()

	/**
	 * An unsafe link shows nothing.
	 *
	 * @param mixed $link The stored value.
	 *
	 * @return void
	 * @spec   openspec/specs/timetable-online-lesson-link/spec.md#scenario-an-unsafe-link-is-refused
	 * @spec   openspec/specs/timetable-online-lesson-link/spec.md#scenario-a-lesson-without-a-link-shows-none
	 */
	#[DataProvider('unsafeLinks')]
	public function testAnUnsafeLinkIsDropped(mixed $link): void {
		self::assertNull($this->projector()->httpsOrNull($link));
	}//end testAnUnsafeLinkIsDropped()

	/**
	 * An https link is kept as it was stored.
	 *
	 * @return void
	 * @spec   openspec/specs/timetable-online-lesson-link/spec.md#scenario-a-learner-joins-from-the-timetable
	 */
	public function testAnHttpsLinkIsKept(): void {
		self::assertSame('https://meet.example.org/les-3b', $this->projector()->httpsOrNull('https://meet.example.org/les-3b'));
	}//end testAnHttpsLinkIsKept()

	/**
	 * The session register property refuses what the page would drop: it
	 * declares the same https-only pattern and allows an empty link.
	 *
	 * @return void
	 */
	public function testTheRegisterRefusesAnUnsafeLink(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true, 512, JSON_THROW_ON_ERROR);
		$property = $register['components']['schemas']['Session']['properties']['onlineMeetingUrl'] ?? $register['components']['schemas']['session']['properties']['onlineMeetingUrl'];

		self::assertTrue($property['nullable']);
		$pattern = '#' . str_replace('#', '\#', $property['pattern']) . '#';
		self::assertSame(1, preg_match($pattern, 'https://meet.example.org/les-3b'));
		self::assertSame(0, preg_match($pattern, 'javascript:alert(1)'));
		self::assertSame(0, preg_match($pattern, 'http://meet.example.org/les'));
	}//end testTheRegisterRefusesAnUnsafeLink()
}//end class
